<?php

namespace App\Services\Daily;

use Carbon\CarbonImmutable;

/**
 * The day a meal is logged to: today, or one of the last days (site.daily.log_back_days; the
 * owner's decision: further back nobody remembers well). Pressing "المطاعم والبراندات" on a past
 * day keeps that day while the person looks for the meal, so its sheet opens on it. It is
 * forgotten once a meal is logged, on opening today, or after KEEP_MINUTES.
 */
class LogDay
{
    private const KEY = 'daily.log_day';

    private const KEEP_MINUTES = 30;

    /** @return list<CarbonImmutable> today first */
    public static function open(): array
    {
        $today = DailyLog::now()->startOfDay();

        return array_map(fn (int $back) => $today->subDays($back), range(0, (int) config('site.daily.log_back_days')));
    }

    /** The day as one of the open ones, or null (odd, in the future, or too far back). */
    public static function parse(?string $day): ?CarbonImmutable
    {
        foreach (self::open() as $open) {
            if ($open->toDateString() === $day) {
                return $open;
            }
        }

        return null;
    }

    public function keep(CarbonImmutable $day): void
    {
        session([self::KEY => ['day' => $day->toDateString(), 'until' => now()->addMinutes(self::KEEP_MINUTES)->timestamp]]);
    }

    public function forget(): void
    {
        session()->forget(self::KEY);
    }

    /** The day kept, or today. */
    public function current(): CarbonImmutable
    {
        $kept = session(self::KEY);
        $day = is_array($kept) && $kept['until'] >= now()->timestamp ? self::parse($kept['day']) : null;

        return $day ?? self::open()[0];
    }
}
