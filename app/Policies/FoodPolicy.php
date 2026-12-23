<?php

namespace App\Policies;

use App\Auth\Access;
use App\Models\User;
use App\Policies\Concerns\FoodDataPolicy;

class FoodPolicy
{
    use FoodDataPolicy;

    /** The whole food database as a file (FoodExport): for whoever builds it, not for every reader. */
    public function export(User $user): bool
    {
        return $user->allows(Access::FOODS_MANAGE);
    }
}
