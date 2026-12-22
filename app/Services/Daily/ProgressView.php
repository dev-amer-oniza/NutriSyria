<?php

namespace App\Services\Daily;

use App\Data\Daily\DayLog;
use App\Data\Daily\Progress;
use App\Data\Daily\WeightCard;
use App\Models\MealLog;
use App\Models\User;
use App\Models\WeightLog;
use Carbon\CarbonImmutable;

/** What "تقدّمي" shows, one week at a time (4a). The same number of queries whatever is in the week. */
class ProgressView
{
    /** The weighings listed under the last four ("كل الوزنات"): two years of weekly ones. */
    private const WEIGHTS = 104;

    public function __construct(
        private readonly NeedsBook $needs,
        private readonly Weighing $weighing,
    ) {}

    /** @return array{progress: Progress, weight: WeightCard} */
    public function for(User $user, ?CarbonImmutable $date = null): array
    {
        $today = DailyLog::now()->startOfDay();
        $date = ($date?->startOfDay() ?? $today)->min($today);
        $start = DailyLog::weekStart($date);
        $needs = $this->needs->open($user);

        $byDay = MealLog::query()->whereBelongsTo($user)
            ->whereDate('eaten_on', '>=', $start->toDateString())
            ->whereDate('eaten_on', '<=', $start->addDays(6)->toDateString())
            ->get()->groupBy(fn (MealLog $e) => $e->eaten_on->toDateString());

        $days = [];
        $guessed = false;
        for ($i = 0; $i < 7; $i++) {
            $day = $start->addDays($i);
            $entries = $byDay->get($day->toDateString())?->all() ?? [];
            $days[] = [
                'date' => $day,
                'eaten' => $entries ? DayLog::total($entries) : null,
                'needs' => $needs->on($day),
                'waiting' => count(array_filter($entries, fn (MealLog $e) => ! $e->counted())),
                'today' => $day->equalTo($today),
                'future' => $day->greaterThan($today),
            ];
            $guessed = $guessed || ($entries && $needs->guessed($day));
        }

        $first = MealLog::query()->whereBelongsTo($user)->min('eaten_on');
        $before = $first !== null && CarbonImmutable::parse($first)->toDateString() < $start->toDateString();

        return [
            'progress' => new Progress(
                $days,
                WeightLog::query()->whereBelongsTo($user)->orderByDesc('weighed_on')->limit(self::WEIGHTS)->get()->all(),
                thisWeek: $start->addWeek()->greaterThan($today),
                previousWeek: $before ? $start->subWeek() : null,
                nextWeek: $start->addWeek()->lessThanOrEqualTo($today) ? $start->addWeek() : null,
                guessed: $guessed,
            ),
            'weight' => $this->weighing->card($user),
        ];
    }
}
