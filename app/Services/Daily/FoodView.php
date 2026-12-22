<?php

namespace App\Services\Daily;

use App\Data\Daily\DayLog;
use App\Data\Daily\FoodChoice;
use App\Data\Nutrition\CriteriaSheet;
use App\Data\Nutrition\MealFacts;
use App\Data\Nutrition\MealFit;
use App\Data\Site\RestaurantFacts;
use App\Enums\MealType;
use App\Http\Requests\Daily\FoodSearchRequest;
use App\Models\User;
use App\Services\Nutrition\Fit\MealFitService;
use App\Services\Site\MealCatalog;
use App\Services\Site\RestaurantDirectory;
use Carbon\CarbonImmutable;

/**
 * "المطاعم" of "متابعتي" (docs/design/yawmi.html): the meals one may log, each with the site's own
 * grade for the person (MealFitCalculator), and the sheet of one, whose grade follows the
 * amount picked. The meals come from the shared catalog cache; the grades are worked out each time.
 */
class FoodView
{
    public function __construct(
        private readonly MealCatalog $catalog,
        private readonly RestaurantDirectory $places,
        private readonly MealFitService $fits,
        private readonly DailyLog $log,
        private readonly LogDay $logDay,
    ) {}

    /**
     * @return array{choices: list<FoodChoice>, left: int, makers: list<RestaurantFacts>, maker: ?RestaurantFacts, judged: bool,
     *     q: string, only: bool, order: string, count: int, day: ?CarbonImmutable}
     */
    public function for(User $user, FoodSearchRequest $request): array
    {
        $sheet = $this->fits->sheetFor($user);
        $makers = array_values(array_filter($this->places->all(), fn (RestaurantFacts $r) => $r->mealCount > 0));
        $maker = array_values(array_filter($makers, fn (RestaurantFacts $r) => $r->id === $request->maker()))[0] ?? null;
        $only = $sheet !== null && $request->onlySuiting();

        $choices = [];
        foreach ($this->catalog->meals(search: $request->search()) as $meal) {
            if ($meal->platform || ($maker && $meal->brandId !== $maker->id)) {
                continue;
            }
            $choice = FoodChoice::of($meal, $this->fits->judge($user, $meal), $sheet->allergens ?? []);
            if (! $only || $choice->suits()) {
                $choices[] = $choice;
            }
        }
        $choices = self::sorted($choices, $request->order());

        return [
            'choices' => array_slice($choices, 0, $request->count()),
            'left' => max(0, count($choices) - $request->count()),
            'makers' => $makers,
            'maker' => $maker,
            'judged' => $sheet !== null,
            'q' => $request->search(),
            'only' => $only,
            'order' => $request->order(),
            'count' => $request->count(),
            'day' => $this->pastDay(),
        ];
    }

    /**
     * One meal's sheet: for every amount one may log, its numbers, its grade as one meal, and what
     * it leaves of the day it would be logged to.
     *
     * @return array{choice: FoodChoice, amounts: list<array<string, mixed>>, first: int, need: ?int, eaten: int, day: CarbonImmutable, past: ?CarbonImmutable, type: ?MealType}
     */
    public function sheet(User $user, MealFacts $meal): array
    {
        $sheet = $this->fits->sheetFor($user);
        $day = $this->logDay->current();
        $past = $this->pastDay();
        $log = $this->log->day($user, $day);
        $per100g = $meal->servingGrams === null;

        $amounts = [];
        foreach (DailyLog::amountsFor($meal) as $amount) {
            $part = $meal->times($amount);
            $fit = $this->fits->judge($user, $part);
            $amounts[] = [
                'amount' => $amount,
                'label' => DailyLog::amountLabel($amount, $per100g, $meal->servingUnit),
                'values' => array_map(fn (string $v) => (int) round($part->nutrients[$v] ?? 0), array_combine(DayLog::VALUES, DayLog::VALUES)),
                'level' => $fit?->level,
                'why' => $fit && $sheet ? self::why($sheet, $fit) : null,
            ];
        }

        return [
            'choice' => FoodChoice::of($meal, $this->fits->judge($user, $meal), $sheet->allergens ?? []),
            'amounts' => $amounts,
            'first' => (int) array_search(1.0, array_column($amounts, 'amount'), true),
            'need' => $log->needs === null ? null : (int) round($log->needs['energy_kcal'] ?? 0),
            'eaten' => (int) $log->eaten['energy_kcal'],
            'day' => $day,
            'past' => $past,
            'type' => $this->logDay->type() ?? ($past ? null : MealType::forHour(DailyLog::now()->hour)),
        ];
    }

    /** Why an amount has its grade, in one line. */
    private static function why(CriteriaSheet $sheet, MealFit $fit): string
    {
        $share = $sheet->meal ? 'غداك بخطة أخصائيّك' : 'حصة الوجبة من احتياجك';
        if ($fit->level === 4) {
            // Up to a tenth over still suits very well: say "about", not "within".
            return ($fit->focus && round($fit->focus['amount']) > round($fit->focus['limit']) ? 'بحدود ' : 'ضمن ').$share.'.';
        }
        if ($fit->focus === null) {
            return $fit->headline;
        }

        // A limit the nutritionist set for one meal is theirs, not a share of the day.
        return $fit->focus['name'].' أكتر من '.($fit->focus['scope'] === 'meal' ? 'الحد اللي حدّده أخصائيّك للوجبة' : $share).'.';
    }

    /** The past day a meal would be logged to, when they came from its plate (LogDay). */
    private function pastDay(): ?CarbonImmutable
    {
        $day = $this->logDay->current();

        return $day->equalTo(LogDay::open()[0]) ? null : $day;
    }

    /**
     * Newest approval first within a tie. By calories or protein, a meal known only per 100 g goes
     * last: 100 g is not a plate to compare.
     *
     * @param  list<FoodChoice>  $choices
     * @return list<FoodChoice>
     */
    private static function sorted(array $choices, string $order): array
    {
        $key = fn (FoodChoice $c): array => match ($order) {
            'kcal' => [$c->meal->servingGrams === null, $c->meal->amount('energy_kcal') ?? INF],
            'protein' => [$c->meal->servingGrams === null, -($c->meal->amount('protein_g') ?? 0)],
            default => [-$c->rank()],
        };
        usort($choices, fn (FoodChoice $a, FoodChoice $b) => $key($a) <=> $key($b));

        return $choices;
    }
}
