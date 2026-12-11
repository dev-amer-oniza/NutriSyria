<?php

namespace App\Data\Calculator;

use Illuminate\Support\Facades\Storage;

/** Where to pay for the calculator: the Sham Cash QR and account ID the admin set in the panel. */
final readonly class PaymentDetails
{
    public function __construct(
        /** The QR picture on the public disk, if uploaded. */
        public ?string $qrPath,
        /** The Sham Cash account ID people copy. */
        public ?string $account,
    ) {}

    /** Both are needed before anyone is asked to pay. */
    public function ready(): bool
    {
        return $this->qrPath !== null && $this->account !== null;
    }

    public function qrUrl(): ?string
    {
        return $this->qrPath ? Storage::disk('public')->url($this->qrPath) : null;
    }
}
