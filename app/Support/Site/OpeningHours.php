<?php

namespace App\Support\Site;

use Carbon\CarbonInterface;

/**
 * A restaurant's opening days and times, and whether it is open at a given moment. Pure.
 *
 * Days are Carbon's dayOfWeek (0 = Sunday … 6 = Saturday); times are "HH:MM". A closing time at
 * or before the opening time runs past midnight (18:00 – 02:00); equal times mean open all day.
 */
final readonly class OpeningHours
{
    /** The Syrian week starts on Saturday. */
    public const WEEK = [6, 0, 1, 2, 3, 4, 5];

    public const DAY_NAMES = [6 => 'السبت', 0 => 'الأحد', 1 => 'الاثنين', 2 => 'الثلاثاء', 3 => 'الأربعاء', 4 => 'الخميس', 5 => 'الجمعة'];

    /** @param  list<int>  $days */
    private function __construct(public array $days, public int $opens, public int $closes) {}

    /**
     * Null unless days and both times are there.
     *
     * @param  array<int|string>|null  $days
     */
    public static function from(?array $days, ?string $opens, ?string $closes): ?self
    {
        $days = array_values(array_intersect(self::WEEK, array_map('intval', $days ?? [])));
        $opens = self::minutes($opens);
        $closes = self::minutes($closes);

        return $days && $opens !== null && $closes !== null ? new self($days, $opens, $closes) : null;
    }

    public function isOpen(CarbonInterface $now): bool
    {
        $minute = $now->hour * 60 + $now->minute;
        $today = in_array($now->dayOfWeek, $this->days, true);

        if ($this->opens === $this->closes) {
            return $today;
        }
        if ($this->opens < $this->closes) {
            return $today && $minute >= $this->opens && $minute < $this->closes;
        }

        // Past midnight: tonight's opening, or the tail of yesterday's.
        $yesterday = in_array(($now->dayOfWeek + 6) % 7, $this->days, true);

        return ($today && $minute >= $this->opens) || ($yesterday && $minute < $this->closes);
    }

    /** "بيفتح الساعة 10 صباحاً" today, "بيفتح السبت 10 صباحاً" on another day; null while open. */
    public function nextOpening(CarbonInterface $now): ?string
    {
        if ($this->isOpen($now)) {
            return null;
        }
        $minute = $now->hour * 60 + $now->minute;
        for ($ahead = 0; $ahead < 8; $ahead++) {
            $day = ($now->dayOfWeek + $ahead) % 7;
            if (in_array($day, $this->days, true) && ($ahead > 0 || $minute < $this->opens)) {
                $when = match ($ahead) {
                    0 => 'الساعة',
                    1 => 'بكرا',
                    default => self::DAY_NAMES[$day],
                };

                return 'بيفتح '.$when.' '.self::time($this->opens);
            }
        }

        return null;
    }

    /** "كل يوم"، "من السبت للخميس"، or the days one by one. */
    public function dayText(): string
    {
        if (count($this->days) === 7) {
            return 'كل يوم';
        }
        $positions = array_map(fn (int $day) => array_search($day, self::WEEK, true), $this->days);
        sort($positions);
        $consecutive = count($positions) >= 3 && end($positions) - $positions[0] === count($positions) - 1;

        return $consecutive
            ? 'من '.self::DAY_NAMES[self::WEEK[$positions[0]]].' لل'.mb_substr(self::DAY_NAMES[self::WEEK[end($positions)]], 2)
            : implode('، ', array_map(fn (int $p) => self::DAY_NAMES[self::WEEK[$p]], $positions));
    }

    /** "10 صباحاً – 6 مساءً", or "24 ساعة". */
    public function timeText(): string
    {
        return $this->opens === $this->closes ? '24 ساعة' : self::time($this->opens).' – '.self::time($this->closes);
    }

    /** "10 صباحاً"، "6:30 مساءً"، "12 ظهراً"، "12 بالليل". */
    public static function time(int $minutes): string
    {
        $hour = intdiv($minutes, 60) % 24;
        $minute = $minutes % 60;
        $clock = ($hour % 12 ?: 12).($minute ? ':'.str_pad((string) $minute, 2, '0', STR_PAD_LEFT) : '');

        return $clock.' '.match (true) {
            $hour === 0 => 'بالليل',
            $hour < 12 => 'صباحاً',
            $hour === 12 => 'ظهراً',
            default => 'مساءً',
        };
    }

    private static function minutes(?string $time): ?int
    {
        return $time !== null && preg_match('/^(\d{1,2}):(\d{2})/', $time, $m) && (int) $m[1] < 24 && (int) $m[2] < 60
            ? (int) $m[1] * 60 + (int) $m[2]
            : null;
    }
}
