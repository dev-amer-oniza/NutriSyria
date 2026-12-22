<?php

namespace App\Services\Daily;

use App\Data\Daily\DayLog;
use App\Data\Daily\WeightCard;
use App\Data\Nutrition\MealFacts;
use App\Enums\MealType;
use App\Models\MealLog;
use App\Models\User;
use App\Services\Site\MealCatalog;
use Carbon\CarbonImmutable;

/**
 * Everything the day's page shows: the day, its four plates (each line with its meal's picture,
 * from the shared catalog cache), the person's usual meals, and the weight.
 */
class DailyView
{
    private const FOUND = 20;

    public function __construct(
        private readonly DailyLog $log,
        private readonly MealCatalog $catalog,
        private readonly UsualMeals $usual,
        private readonly Weighing $weighing,
    ) {}

    /**
     * @return array{day: DayLog, type: MealType, weight: WeightCard, state: array<string, mixed>,
     *     plates: array<string, list<array{log: MealLog, meal: ?MealFacts}>>,
     *     usual: array<string, list<array{meal: MealFacts, amount: float}>>, recent: list<array{meal: MealFacts, amount: float}>}
     */
    public function for(User $user, ?CarbonImmutable $date = null): array
    {
        $day = $this->log->day($user, $date);

        $plates = array_fill_keys(array_column(MealType::cases(), 'value'), []);
        foreach ($day->entries as $entry) {
            $plates[$entry->meal_type->value][] = [
                'log' => $entry,
                'meal' => $entry->product_id ? $this->catalog->find($entry->product_id) : null,
            ];
        }

        return [
            'day' => $day,
            'type' => MealType::forHour(DailyLog::now()->hour),
            'plates' => $plates,
            ...($day->open ? $this->usual->for($user, $day->entries) : ['usual' => [], 'recent' => []]),
            'weight' => $this->weighing->card($user),
            'state' => self::state($day),
        ];
    }

    /**
     * "دوّر عند المطاعم": what the sheet lists for a search, a whole plate (or piece, or 100 g) of
     * each. The Syrian kitchen is not logged, so it is not found here. Empty = the newest meals.
     *
     * @return array{found: list<array{meal: MealFacts, amount: float}>, more: bool}
     */
    public function search(string $text = '', int $limit = self::FOUND): array
    {
        $meals = array_values(array_filter($this->catalog->meals(search: $text), fn (MealFacts $m) => ! $m->platform));

        return [
            'found' => array_map(fn (MealFacts $m) => ['meal' => $m, 'amount' => 1.0], array_slice($meals, 0, $limit)),
            'more' => count($meals) > $limit,
        ];
    }

    /**
     * The day's numbers for the page's script (Alpine `day`), which changes an amount at once
     * and adds up exactly as DayLog::total does: each line rounded, then summed.
     *
     * @return array{needs: ?array<string, float>, lines: list<array<string, mixed>>}
     */
    private static function state(DayLog $day): array
    {
        $lines = [];
        foreach ($day->entries as $entry) {
            if (! $entry->counted()) {
                continue;
            }
            $lines[] = [
                'id' => $entry->id,
                'type' => $entry->meal_type->value,
                'amount' => $entry->amount,
                // Of one plate (or piece, or 100 g).
                'per' => array_map(fn (string $v) => (float) $entry->{$v} / $entry->amount, array_combine(DayLog::VALUES, DayLog::VALUES)),
                'steps' => array_map(fn (float $a) => [
                    'amount' => $a,
                    'short' => DailyLog::amountShort($a, $entry->per_100g),
                    'label' => DailyLog::amountLabel($a, $entry->per_100g, $entry->serving_unit),
                ], DailyLog::amountsOf($entry->per_100g, $entry->serving_unit)),
                'url' => route('site.daily.update', $entry->id, absolute: false),
            ];
        }

        return ['needs' => $day->needs, 'lines' => $lines];
    }
}
