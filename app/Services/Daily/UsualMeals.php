<?php

namespace App\Services\Daily;

use App\Data\Nutrition\MealFacts;
use App\Enums\MealType;
use App\Models\MealLog;
use App\Models\User;
use App\Services\Site\MealCatalog;

/**
 * What a person has eaten lately, to log again in one press: "أكلاتك المعتادة" at each meal (more
 * than once, with the amount they usually take), and "أكلاتك الأخيرة" of any meal (with the amount
 * of the last time). One query for both; only meals still on the site.
 */
class UsualMeals
{
    private const DAYS = 60;

    private const TIMES = 2;

    private const MAX = 2;

    private const RECENT = 4;

    public function __construct(private readonly MealCatalog $catalog) {}

    /**
     * @param  list<MealLog>  $today  the day's lines: a meal already on its plate is not offered again
     * @return array{usual: array<string, list<array{meal: MealFacts, amount: float}>>, recent: list<array{meal: MealFacts, amount: float}>}
     *                                                                                                                                       the usual ones by MealType value
     */
    public function for(User $user, array $today): array
    {
        $rows = MealLog::query()->whereBelongsTo($user)
            ->whereNotNull('product_id')
            ->whereDate('eaten_on', '>=', DailyLog::now()->subDays(self::DAYS)->toDateString())
            ->groupBy('meal_type', 'product_id', 'amount')
            ->selectRaw('meal_type, product_id, amount, count(*) as times, max(id) as last')
            ->toBase()->get();

        $eaten = [];
        foreach ($today as $entry) {
            $eaten[$entry->meal_type->value][$entry->product_id] = true;
        }

        $usual = [];
        foreach (MealType::cases() as $type) {
            $usual[$type->value] = $rows->where('meal_type', $type->value)
                ->groupBy('product_id')
                ->filter(fn ($same, $id) => $same->sum('times') >= self::TIMES && ! isset($eaten[$type->value][$id]))
                ->sortByDesc(fn ($same) => $same->sum('times'))
                ->map(fn ($same, $id) => $this->again((int) $id, (float) $same->sortByDesc('times')->first()->amount))
                ->filter()->take(self::MAX)->values()->all();
        }

        $recent = $rows->sortByDesc('last')->unique('product_id')
            ->map(fn ($row) => $this->again((int) $row->product_id, (float) $row->amount))
            ->filter()->take(self::RECENT)->values()->all();

        return ['usual' => $usual, 'recent' => $recent];
    }

    /** @return array{meal: MealFacts, amount: float}|null null when it cannot be logged like this any more */
    private function again(int $id, float $amount): ?array
    {
        $meal = $this->catalog->find($id);

        return $meal && ! $meal->platform && in_array($amount, DailyLog::amountsFor($meal), true)
            ? ['meal' => $meal, 'amount' => $amount] : null;
    }
}
