<?php

namespace App\Data\Daily;

use Carbon\CarbonInterface;

/** A person's daily needs over time (NeedsBook): what they need today, and what they needed on a past day. */
final readonly class KeptNeeds
{
    /**
     * @param  array<string, float>|null  $now  DayLog::VALUES => amount; null while the profile is incomplete
     * @param  array<string, array<string, float>>  $rows  'Y-m-d' it began => the same, oldest first
     */
    public function __construct(
        public string $today,
        public ?array $now,
        public array $rows,
    ) {}

    /**
     * The needs of one day. A day before the first kept row takes that row, the nearest we know.
     *
     * @return array<string, float>|null
     */
    public function on(CarbonInterface $day): ?array
    {
        $date = $day->toDateString();
        if ($date >= $this->today || $this->now === null) {
            return $this->now;
        }

        $needs = null;
        foreach ($this->rows as $since => $row) {
            if ($needs !== null && $since > $date) {
                break;
            }
            $needs = $row;
        }

        return $needs ?? $this->now;
    }

    /** From before we kept the needs: the day is measured against the nearest we know. */
    public function guessed(CarbonInterface $day): bool
    {
        return $this->now !== null && $day->toDateString() < (array_key_first($this->rows) ?? $this->today);
    }
}
