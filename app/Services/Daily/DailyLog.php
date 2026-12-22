<?php

namespace App\Services\Daily;

use App\Data\Daily\DayLog;
use App\Data\Daily\KeptNeeds;
use App\Data\Nutrition\MealFacts;
use App\Enums\BrandKind;
use App\Enums\MealSource;
use App\Enums\MealType;
use App\Enums\ServingUnit;
use App\Models\MealLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * "اليوم" of "متابعتي": what a person ate, day by day. A meal is logged with the values of the part eaten,
 * kept as they were (a later recipe change never rewrites the past), and measured against what the
 * person needed that day (NeedsBook). Reading a day costs the same queries whatever is in it.
 */
class DailyLog
{
    /** Kept finely (meal_logs): the day rounds once, to the same number as the meal's page. */
    private const DECIMALS = 4;

    public function __construct(private readonly NeedsBook $needs) {}

    /** "Now" on the person's clock (config site.daily.timezone). */
    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(config('site.daily.timezone'));
    }

    /** ?date=2026-11-24 in a link to a past day; anything odd is null (today). */
    public static function dateOf(mixed $text): ?CarbonImmutable
    {
        return is_string($text) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $text)
            ? (rescue(fn () => CarbonImmutable::createFromFormat('Y-m-d', $text, config('site.daily.timezone')), null, false) ?: null)
            : null;
    }

    /** @return list<float> the amounts one may log of this meal */
    public static function amountsFor(MealFacts $meal): array
    {
        return self::amountsOf($meal->servingGrams === null, $meal->servingUnit);
    }

    /** @return list<float> the same for a line already logged (a unit is null in the oldest) */
    public static function amountsOf(bool $per100g, ?ServingUnit $unit): array
    {
        return config(match (true) {
            $per100g => 'site.daily.per_100g',
            $unit?->countable() => 'site.daily.pieces',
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

    /** The same on a small counter: "½", "1½", "3", "150 غ". */
    public static function amountShort(float $amount, bool $per100g): string
    {
        if ($per100g) {
            return self::amountLabel($amount, true);
        }
        $whole = (int) $amount;
        $part = ['0.25' => '¼', '0.5' => '½', '0.75' => '¾'][(string) round($amount - $whole, 2)] ?? '';

        return ($whole || $part === '' ? $whole : '').$part;
    }

    public function log(User $user, MealFacts $meal, float $amount, MealType $type, ?CarbonImmutable $day = null): MealLog
    {
        if (! in_array($amount, self::amountsFor($meal), true)) {
            throw new InvalidArgumentException('Not an amount one may log of this meal.');
        }

        $values = [];
        foreach (DayLog::VALUES as $value) {
            $values[$value] = isset($meal->nutrients[$value]) ? round($meal->nutrients[$value] * $amount, self::DECIMALS) : 0.0;
        }

        $log = new MealLog;
        $log->forceFill([
            'user_id' => $user->getKey(),
            'eaten_on' => ($day ?? self::now())->toDateString(),
            'eaten_at' => now(),
            'meal_type' => $type,
            'product_id' => $meal->id,
            'source' => self::sourceOf($meal),
            'name' => $meal->name,
            'amount' => $amount,
            'per_100g' => $meal->servingGrams === null,
            'serving_unit' => $meal->servingUnit->value,
            ...$values,
        ])->save();

        return $log;
    }

    /** Changes how much of a counted line was eaten; its values follow, from those it was logged with. */
    public function changeAmount(User $user, int $id, float $amount): MealLog
    {
        $entry = MealLog::query()->whereBelongsTo($user)->findOrFail($id);
        if (! $entry->counted() || ! in_array($amount, self::amountsOf($entry->per_100g, $entry->serving_unit), true)) {
            throw new InvalidArgumentException('Not an amount one may log of this meal.');
        }

        $values = [];
        foreach (DayLog::VALUES as $value) {
            $values[$value] = round((float) $entry->{$value} / $entry->amount * $amount, self::DECIMALS);
        }
        $entry->forceFill(['amount' => $amount, ...$values])->save();

        return $entry;
    }

    /**
     * Takes one of the person's own entries off their day (someone else's is "not found"). It can
     * be brought back until their next removal: only the last one removed is kept.
     */
    public function remove(User $user, int $id): MealLog
    {
        $entry = MealLog::withTrashed()->whereBelongsTo($user)->findOrFail($id);
        if (! $entry->trashed()) { // a double press finds it removed already
            MealLog::onlyTrashed()->whereBelongsTo($user)->forceDelete();
            $entry->delete();
        }

        return $entry;
    }

    /** "تراجع": the line just removed, back on its day. */
    public function restore(User $user, int $id): MealLog
    {
        $entry = MealLog::withTrashed()->whereBelongsTo($user)->findOrFail($id);
        $entry->restore();

        return $entry;
    }

    private static function sourceOf(MealFacts $meal): MealSource
    {
        return match (true) {
            $meal->platform => MealSource::Kitchen,
            $meal->brandKind === BrandKind::Brand->getLabel() => MealSource::Brand,
            default => MealSource::Restaurant,
        };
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

        $needs = $this->needs->open($user);
        $week = $this->week($user, $date, $today, $needs);
        $weekStart = $week[0]['date'];
        $first = MealLog::query()->whereBelongsTo($user)->min('eaten_on');

        return new DayLog(
            $date, $date->equalTo($today), $entries, DayLog::total($entries), $needs->on($date), $week,
            // Back a week at a time, as far as the week of the first logged meal.
            previousWeek: $first !== null && CarbonImmutable::parse($first)->lessThan($weekStart) ? $date->subWeek() : null,
            nextWeek: $weekStart->addWeek()->lessThanOrEqualTo($today) ? $date->addWeek()->min($today) : null,
            open: LogDay::parse($date->toDateString()) !== null,
        );
    }

    /** The week starts on Saturday, as in Syria. */
    public static function weekStart(CarbonImmutable $date): CarbonImmutable
    {
        return $date->subDays(($date->dayOfWeek + 1) % 7);
    }

    /** @return list<array{date: CarbonImmutable, logged: bool, kcal: float, need: float, today: bool, future: bool}> */
    private function week(User $user, CarbonImmutable $date, CarbonImmutable $today, KeptNeeds $needs): array
    {
        $start = self::weekStart($date);
        $end = $start->addDays(6);

        $logged = MealLog::query()->whereBelongsTo($user)
            ->whereDate('eaten_on', '>=', $start->toDateString())
            ->whereDate('eaten_on', '<=', $end->toDateString())
            ->groupBy('eaten_on')->selectRaw('eaten_on, sum(energy_kcal) as kcal')
            ->toBase()->get()
            ->mapWithKeys(fn ($d) => [CarbonImmutable::parse($d->eaten_on)->toDateString() => (float) $d->kcal]);

        $days = [];
        for ($day = $start; $day->lessThanOrEqualTo($end); $day = $day->addDay()) {
            $days[] = [
                'date' => $day,
                'logged' => $logged->has($day->toDateString()),
                'kcal' => $logged->get($day->toDateString(), 0.0),
                'need' => $needs->on($day)['energy_kcal'] ?? 0.0,
                'today' => $day->equalTo($today),
                'future' => $day->greaterThan($today),
            ];
        }

        return $days;
    }
}
