<?php

namespace App\Services\Daily;

use App\Data\Daily\DayLog;
use App\Data\Nutrition\MealFacts;
use App\Enums\MealType;
use App\Enums\ServingUnit;
use App\Models\MealLog;
use App\Models\User;
use App\Services\Nutrition\Fit\MealFitService;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * "يومي": what a person ate, day by day. A meal is logged with the values of the part eaten,
 * kept as they were (a later recipe change never rewrites the past). Reading a day costs three
 * queries whatever is in it: the day's entries, the week's logged dates, and the first logged day
 * (how far back "الأسبوع الماضي" goes).
 */
class DailyLog
{
    public function __construct(private readonly MealFitService $fits) {}

    /** "Now" on the person's clock (config site.daily.timezone). */
    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(config('site.daily.timezone'));
    }

    /** @return list<float> the amounts one may log of this meal */
    public static function amountsFor(MealFacts $meal): array
    {
        return config(match (true) {
            $meal->servingGrams === null => 'site.daily.per_100g',
            $meal->servingUnit->countable() => 'site.daily.pieces',
            default => 'site.daily.plates',
        });
    }

    /**
     * "نص الصحن", "قطعتين", "200 غ": an amount in words. Without a unit (logs from before units
     * existed) it says "الحصة".
     */
    public static function amountLabel(float $amount, bool $per100g, ?ServingUnit $unit = null): string
    {
        if ($per100g) {
            return (int) round($amount * 100).' غ';
        }
        if ($unit !== null) {
            return $unit->amount($amount);
        }

        return match (true) {
            $amount >= 2.0 => 'حصتين',
            $amount >= 1.5 => 'حصة ونص',
            $amount >= 1.0 => 'الحصة كاملة',
            $amount >= 0.75 => 'تلت أرباع الحصة',
            $amount >= 0.5 => 'نص الحصة',
            default => 'ربع الحصة',
        };
    }

    /** @param  ?string  $name  shown on the day instead of the meal's name ("مجدرة (طبختك)") */
    public function log(User $user, MealFacts $meal, float $amount, MealType $type, ?string $name = null): MealLog
    {
        if (! in_array($amount, self::amountsFor($meal), true)) {
            throw new InvalidArgumentException('Not an amount one may log of this meal.');
        }

        $now = self::now();
        $values = [];
        foreach (DayLog::VALUES as $value) {
            $values[$value] = isset($meal->nutrients[$value]) ? round($meal->nutrients[$value] * $amount, 1) : 0.0;
        }

        $log = new MealLog;
        $log->forceFill([
            'user_id' => $user->getKey(),
            'eaten_on' => $now->toDateString(),
            'eaten_at' => now(),
            'meal_type' => $type,
            // A blank meal from the calculator is no product (id 0).
            'product_id' => $meal->id ?: null,
            'name' => $name ?? $meal->name,
            'amount' => $amount,
            'per_100g' => $meal->servingGrams === null,
            'serving_unit' => $meal->servingUnit->value,
            ...$values,
        ])->save();

        return $log;
    }

    /** Takes one of the person's own entries off their day (someone else's is "not found"). */
    public function remove(User $user, int $id): void
    {
        MealLog::query()->whereBelongsTo($user)->findOrFail($id)->delete();
    }

    public function day(User $user, ?CarbonImmutable $date = null): DayLog
    {
        $today = self::now()->startOfDay();
        $date = ($date ?? $today)->startOfDay();
        if ($date->greaterThan($today)) {
            $date = $today;
        }

        $entries = MealLog::query()->whereBelongsTo($user)
            ->whereDate('eaten_on', $date->toDateString())
            ->orderBy('eaten_at')->orderBy('id')
            ->get()->all();

        $eaten = array_fill_keys(DayLog::VALUES, 0.0);
        foreach ($entries as $entry) {
            foreach (DayLog::VALUES as $value) {
                $eaten[$value] += (float) ($entry->{$value} ?? 0);
            }
        }

        $week = $this->week($user, $date, $today);
        $weekStart = $week[0]['date'];
        $first = MealLog::query()->whereBelongsTo($user)->min('eaten_on');

        return new DayLog(
            $date, $date->equalTo($today), $entries, $eaten, $this->needs($user), $week,
            // Back a week at a time, as far as the week of the first logged meal.
            previousWeek: $first !== null && CarbonImmutable::parse($first)->lessThan($weekStart) ? $date->subWeek() : null,
            nextWeek: $weekStart->addWeek()->lessThanOrEqualTo($today) ? $date->addWeek()->min($today) : null,
        );
    }

    /** @return array<string, float>|null the four daily needs from the person's criteria sheet */
    private function needs(User $user): ?array
    {
        $sheet = $this->fits->sheetFor($user);
        if (! $sheet) {
            return null;
        }

        $needs = [];
        foreach (DayLog::VALUES as $value) {
            $needs[$value] = (float) ($sheet->get($value)->value ?? 0);
        }

        return $needs;
    }

    /** @return list<array{date: CarbonImmutable, logged: bool, today: bool, future: bool}> */
    private function week(User $user, CarbonImmutable $date, CarbonImmutable $today): array
    {
        // The week starts on Saturday, as in Syria.
        $start = $date->subDays(($date->dayOfWeek + 1) % 7);
        $end = $start->addDays(6);

        $logged = MealLog::query()->whereBelongsTo($user)
            ->whereDate('eaten_on', '>=', $start->toDateString())
            ->whereDate('eaten_on', '<=', $end->toDateString())
            ->distinct()->pluck('eaten_on')
            ->map(fn ($d) => CarbonImmutable::parse($d)->toDateString())
            ->flip();

        $days = [];
        for ($day = $start; $day->lessThanOrEqualTo($end); $day = $day->addDay()) {
            $days[] = [
                'date' => $day,
                'logged' => $logged->has($day->toDateString()),
                'today' => $day->equalTo($today),
                'future' => $day->greaterThan($today),
            ];
        }

        return $days;
    }
}
