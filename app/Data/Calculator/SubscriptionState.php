<?php

namespace App\Data\Calculator;

use Carbon\CarbonInterface;

/** What the subscription page says to a person: subscribed until, receipt waiting, or last receipt rejected. */
final readonly class SubscriptionState
{
    public function __construct(
        public ?CarbonInterface $activeUntil = null,
        /** When the waiting receipt was sent, if one waits. */
        public ?CarbonInterface $pendingSince = null,
        /** The admin's reason, when the latest receipt was rejected and nothing waits. */
        public ?string $rejectedReason = null,
    ) {}

    public function active(): bool
    {
        return $this->activeUntil !== null;
    }

    public function pending(): bool
    {
        return $this->pendingSince !== null;
    }
}
