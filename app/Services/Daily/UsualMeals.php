<?php

namespace App\Services\Daily;

use App\Data\Nutrition\MealFacts;
use App\Enums\MealType;
use App\Models\MealLog;
use App\Models\User;
use App\Services\Site\MealCatalog;

/**
 * "أكلاتك المعتادة، بضغطة": what a person has eaten at each meal more than once lately, with the
 * amount they usually take, to log again in one press. One query; only meals still on the site.
 */
class UsualMeals
{
    private const DAYS = 60;

    private const TIMES = 2;

    private const MAX = 2;

    public function __construct(private readonly MealCatalog $catalog) {}

    /**
     * @param  list<MealLog>  $today  the day's lines: a meal already on its plate is not offered again
     * @return array<string, list<array{meal: MealFacts, amount: float}>> by MealType value
     */
    public function for(User $user, array $today): array
    {
        $rows = MealLog::query()->whereBelongsTo($user)
            ->whereNotNull('product_id')
            ->whereDate('eaten_on', '>=', DailyLog::now()->subDays(self::DAYS)->toDateString())
            ->groupBy('meal_type', 'product_id', 'amount')
            ->selectRaw('meal_type, product_id, amount, count(*) as times')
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
                ->map(function ($same, $id) {
                    $meal = $this->catalog->find((int) $id);
                    $amount = (float) $same->sortByDesc('times')->first()->amount;

                    return $meal && ! $meal->platform && in_array($amount, DailyLog::amountsFor($meal), true)
                        ? ['meal' => $meal, 'amount' => $amount] : null;
                })
                ->filter()->take(self::MAX)->values()->all();
        }

        return $usual;
    }
}
