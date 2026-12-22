<?php

namespace App\Data\Daily;

use Carbon\CarbonImmutable;

/** "وزنك" on the day: the latest weight, how it moved, and the way to the goal weight if one is set. */
final readonly class WeightCard
{
    public function __construct(
        /** The latest weighing, else the profile's weight, else null. */
        public ?float $current,
        /** The day of the latest weighing; null before the first one. */
        public ?CarbonImmutable $weighedOn,
        /** Latest minus the first of the last weighings (negative = lost), with the weeks between. */
        public ?float $change,
        public int $changeWeeks,
        /** No weighing yet, or the last one is a week old or more. */
        public bool $due,
        /** Days since the last weighing (null before the first). */
        public ?int $daysSince,
        /** The weight they started from and the one they are heading for (both or neither). */
        public ?float $start = null,
        public ?float $goal = null,
    ) {}

    /** Moved towards the goal so far (negative = away from it). */
    public function done(): float
    {
        return round($this->goal < $this->start ? $this->start - $this->current : $this->current - $this->start, 1);
    }

    /** Still to go (zero once there, or past it). */
    public function left(): float
    {
        return round(max(0.0, abs($this->goal - $this->start) - $this->done()), 1);
    }

    /** How far along the way, 0–100. */
    public function percent(): int
    {
        return (int) round(max(0.0, min(1.0, $this->done() / abs($this->goal - $this->start))) * 100);
    }
}
