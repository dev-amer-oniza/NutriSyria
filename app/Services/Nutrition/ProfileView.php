<?php

namespace App\Services\Nutrition;

use App\Data\Daily\WeightCard;
use App\Data\Nutrition\CriteriaSheet;
use App\Data\Nutrition\CriterionValue;
use App\Enums\Allergen;
use App\Enums\Goal;
use App\Models\User;
use App\Models\UserProfile;
use App\Services\Daily\NeedsBook;
use App\Services\Daily\Weighing;
use App\Services\Nutrition\Criteria\BmiCalculator;
use App\Services\Nutrition\Criteria\PersonalCriteria;
use App\Services\Nutrition\Fit\MealFitService;

/**
 * What "ملفي" shows someone without a nutritionist: the goal with what each other goal would give,
 * the limits and the working behind them, and the lines of the body and the activity.
 */
class ProfileView
{
    /** The goal weight moves by half kilos, and a gain goes this far at most. */
    private const STEP = 0.5;

    private const MOST_GAIN = 30;

    /** Where the goal weight starts from, this far off the weight now. */
    private const FIRST = 4;

    public function __construct(
        private readonly UserProfileService $profiles,
        private readonly PersonalCriteria $criteria,
        private readonly MealFitService $fits,
        private readonly NeedsBook $needs,
        private readonly Weighing $weighing,
    ) {}

    /** @return array<string, mixed> */
    public function for(User $user): array
    {
        $profile = $this->profiles->profileOf($user);
        $full = $profile->hasBody() && $profile->hasActivity();
        $sheet = $full ? $this->fits->sheetFor($user) : null;
        if ($sheet) {
            // The needs changed here: from today, and the days before keep theirs.
            $this->needs->open($user, $sheet);
        }
        $weight = $this->weighing->card($user);

        return [
            'profile' => $profile,
            'full' => $full,
            'sheet' => $sheet,
            'weight' => $weight,
            'bmi' => $profile->bmi(),
            'goals' => $sheet ? $this->goals($profile, $sheet, $weight) : [],
            'limits' => $sheet ? $this->limits($sheet) : [],
            'steps' => $sheet ? $this->steps($profile, $sheet) : [],
            'rows' => $profile->hasBody() ? $this->rows($profile, $weight) : [],
            'allergies' => array_map(fn (string $a) => Allergen::from($a)->label(), $profile->allergies ?? []),
        ];
    }

    /**
     * Each goal's day, worked out by the same calculator, so choosing one can be weighed before it
     * is saved; and how far a goal weight may go.
     *
     * @return array<string, array{kcal: int, grams: array<string, int>, shares: array<string, int>, notes: list<string>, weights: ?array{low: float, high: float, first: float}}>
     */
    private function goals(UserProfile $profile, CriteriaSheet $current, WeightCard $weight): array
    {
        $bmi = new BmiCalculator(config('nutrition_criteria.bmi'));
        $goals = [];
        foreach (Goal::cases() as $goal) {
            $sheet = $goal === $profile->goal ? $current : $this->criteria->withGoal($profile, $goal);
            $body = $bmi->assess((float) $profile->height_cm, (float) $profile->weight_kg, $goal);
            $goals[$goal->value] = [
                'kcal' => (int) round($sheet->get('energy_kcal')->value),
                'grams' => array_map(fn (string $key) => (int) round($sheet->get($key)->value),
                    ['protein' => 'protein_g', 'carbs' => 'carbohydrate_g', 'fat' => 'fat_g']),
                'shares' => $sheet->template['macros'],
                'notes' => array_values(array_filter([
                    $body->warning,
                    match (true) {
                        $sheet->energy['held'] => 'احتياجك أصلاً قريب من الحد الآمن، فما نقّصنا منه. زيد حركتك أو استشير أخصائي.',
                        $sheet->energy['floored'] => 'وقّفنا عند الحد الآمن، فالتنزيل بيكون أبطأ.',
                        default => null,
                    },
                    $sheet->energy['unusual'] ? 'الرقم مو معتاد لنشاطك. راجع يومك ورياضتك من «جسمك ونشاطك».' : null,
                ])),
                'weights' => $this->weights($goal, (float) $weight->current, $body->healthyMinKg),
            ];
        }

        return $goals;
    }

    /** @return array{low: float, high: float, first: float}|null null when the goal has no weight to head for */
    private function weights(Goal $goal, float $now, float $healthyMin): ?array
    {
        $half = fn (float $kg, callable $round) => $round($kg / self::STEP) * self::STEP;
        [$low, $high, $first] = match ($goal) {
            Goal::Lose => [$half($healthyMin, 'ceil'), $half($now - 0.1, 'floor'), $now - self::FIRST],
            Goal::Gain => [$half($now + 0.1, 'ceil'), min($half($now + self::MOST_GAIN, 'floor'), (float) config('site.daily.weight_kg.max')), $now + self::FIRST],
            Goal::Maintain => [1, 0, 0],
        };

        return $low > $high ? null : ['low' => $low, 'high' => $high, 'first' => max($low, min($high, round($first)))];
    }

    /** @return list<array{name: string, text: string, hint: ?string}> */
    private function limits(CriteriaSheet $sheet): array
    {
        $line = function (string $key, string $name, ?string $hint = null) use ($sheet): ?array {
            $limit = $sheet->get($key);

            return $limit ? ['name' => $name, 'text' => $this->limitText($limit, $hint !== null), 'hint' => $hint] : null;
        };

        return array_values(array_filter([
            $line('fiber_g', 'الألياف'),
            $line('sodium_mg', 'الملح (صوديوم)'),
            $line('fat_sat_g', 'الدهون المشبعة'),
            $line('sugars_g', 'السكريات', 'للمعلومة بس، لأن أرقامنا بتشمل سكر الفواكه والحليب'),
        ]));
    }

    private function limitText(CriterionValue $limit, bool $info): string
    {
        $value = number_format(round($limit->value)).' '.$limit->unit;

        return $info ? "حوالي {$value}" : ($limit->bound === 'min' ? "{$value} وفوق" : "تحت {$value}");
    }

    /**
     * The calories, one step a line; the steps add up to the need as shown.
     *
     * @return list<array{name: string, hint: string, kcal: int}>
     */
    private function steps(UserProfile $profile, CriteriaSheet $sheet): array
    {
        $energy = $sheet->energy;

        return [
            ['name' => 'جسمك وهو مرتاح', 'hint' => 'من وزنك وطولك وعمرك وجنسك', 'kcal' => $energy['bmr']],
            ['name' => 'حركة يومك', 'hint' => $profile->daily_life->label(), 'kcal' => $energy['base'] - $energy['bmr']],
            ['name' => 'رياضتك', 'hint' => $profile->exercises ? 'موزّعة على أيام الأسبوع' : 'بلا رياضة', 'kcal' => $energy['tdee'] - $energy['base']],
            ['name' => 'هدفك', 'hint' => $profile->goal->label(), 'kcal' => $energy['adjustment']],
        ];
    }

    /**
     * The lines of "جسمك ونشاطك": each opens its own question.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    private function rows(UserProfile $profile, WeightCard $weight): array
    {
        $rows = [
            'who' => ['إنت', "{$profile->sex->label()}، {$profile->age()} سنة"],
            'height' => ['الطول', $profile->height_cm.' سم'],
            'weight' => ['الوزن', $weight->current.' كغ'],
        ];
        if (! $profile->hasActivity()) {
            return $rows;
        }

        $sports = array_map(fn (array $e) => config("nutrition_criteria.exercises.{$e['type']}.label") ?? $e['type'], $profile->exercises ?? []);
        $days = count($sports) === 1 ? (int) $profile->exercises[0]['times'] : $profile->training_days;

        return $rows + [
            'day' => ['يومك', $profile->daily_life->label().($profile->daily_life->hasWorkDays() && $profile->work_days ? '، '.self::days($profile->work_days) : '')],
            'sport' => ['الرياضة', $sports ? implode('، ', array_unique($sports)).($days ? '، '.self::days($days) : '') : 'بلا رياضة'],
        ];
    }

    private static function days(int $n): string
    {
        return ($n === 1 ? 'يوم' : ($n === 2 ? 'يومين' : "{$n} أيام")).' بالأسبوع';
    }
}
