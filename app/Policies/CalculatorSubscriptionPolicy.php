<?php

namespace App\Policies;

use App\Models\CalculatorSubscription;
use App\Models\User;
use App\Policies\Concerns\DeniesByDefault;

/**
 * "اشتراكات الحاسبة": the admin reads the receipts and activates or rejects them. Receipts come
 * from the site only, never made or edited in the panel.
 */
class CalculatorSubscriptionPolicy
{
    use DeniesByDefault;

    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function view(User $user, CalculatorSubscription $subscription): bool
    {
        return $user->isSuperAdmin();
    }

    /** The receipt file itself (private; ReceiptController). */
    public function viewReceipt(User $user, CalculatorSubscription $subscription): bool
    {
        return $user->isSuperAdmin() && $subscription->receipt_path !== null;
    }

    /** Activate it, or reject it with a reason. */
    public function answer(User $user, CalculatorSubscription $subscription): bool
    {
        return $user->isSuperAdmin() && $subscription->isPending();
    }
}
