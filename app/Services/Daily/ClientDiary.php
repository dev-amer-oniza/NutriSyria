<?php

namespace App\Services\Daily;

use App\Data\Daily\DayLog;
use App\Data\Daily\Diary;
use App\Data\Daily\KeptNeeds;
use App\Models\MealLog;
use App\Models\User;
use App\Models\WeightLog;

/**
 * A client's "متابعتي" for their nutritionist's file (ViewClient): the last DAYS days and the last
 * weighings, in three queries. The panel page checks the link (ClientResource: an accepted link
 * of this nutritionist only), so this only reads.
 */
class ClientDiary
{
    public const DAYS = 14;

    public const WEIGHTS = 8;

    public function __construct(private readonly NeedsBook $needs) {}

    public function for(User $client): Diary
    {
        $today = DailyLog::now()->startOfDay();
        $from = $today->subDays(self::DAYS - 1);

        $byDay = MealLog::query()->whereBelongsTo($client)
            ->whereDate('eaten_on', '>=', $from->toDateString())
            ->orderBy('eaten_at')->orderBy('id')
            ->get()
            ->groupBy(fn (MealLog $e) => $e->eaten_on->toDateString());

        $rows = $this->needs->rows($client);
        $needs = new KeptNeeds($today->toDateString(), $rows ? end($rows) : null, $rows);

        $days = [];
        for ($day = $today; $day->greaterThanOrEqualTo($from); $day = $day->subDay()) {
            $entries = $byDay->get($day->toDateString())?->all() ?? [];
            $days[] = [
                'date' => $day,
                'entries' => array_values($entries),
                'eaten' => DayLog::total($entries),
                // What the client needed that day; today's (or none kept yet) is the file's own.
                'need' => $day->equalTo($today) ? null : ($needs->on($day)['energy_kcal'] ?? null),
                'waiting' => count(array_filter($entries, fn (MealLog $e) => ! $e->counted())),
            ];
        }

        $weights = WeightLog::query()->whereBelongsTo($client)
            ->orderByDesc('weighed_on')->limit(self::WEIGHTS)->get()->all();

        return new Diary($days, $weights);
    }
}
