<?php

namespace App\Data\Calculator;

use Carbon\CarbonImmutable;

/**
 * Where a person stands with the meal calculator's free trials, for the counter on the page and
 * in each analysis's answer.
 */
final readonly class TrialStatus
{
    public function __construct(
        /** Nutritionists, admins and subscribers: no counter at all. */
        public bool $unlimited,
        /** Trials not started yet. */
        public int $trialsLeft = 0,
        /** The trial the last analysis went to, if any. */
        public ?int $trialId = null,
        /** Edits left in that trial. */
        public int $editsLeft = 0,
        /** A subscriber's paid period ends then (unlimited until it does). */
        public ?CarbonImmutable $subscribedUntil = null,
    ) {}

    /** Nothing more may be analysed: no trial left, and none open with an edit in it. */
    public function usedUp(): bool
    {
        return ! $this->unlimited && $this->trialsLeft === 0 && $this->editsLeft === 0;
    }

    /** @return array{unlimited: bool, trials_left: int, trial: ?int, edits_left: int} for the page's script */
    public function toArray(): array
    {
        return [
            'unlimited' => $this->unlimited,
            'trials_left' => $this->trialsLeft,
            'trial' => $this->trialId,
            'edits_left' => $this->editsLeft,
        ];
    }
}
