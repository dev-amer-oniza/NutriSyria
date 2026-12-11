<?php

namespace App\Policies;

use App\Models\IngredientRequest;
use App\Models\User;
use App\Policies\Concerns\DeniesByDefault;

/**
 * "مكوّنات مطلوبة": the admins add foods (USDA search, "من مصدر آخر"), so they read the
 * ingredients people asked for in the meal calculator and answer them. Requests come from the
 * site, never made in the panel; the admin may delete them.
 */
class IngredientRequestPolicy
{
    use DeniesByDefault;

    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function view(User $user, IngredientRequest $request): bool
    {
        return $user->isSuperAdmin();
    }

    public function delete(User $user, IngredientRequest $request): bool
    {
        return $user->isSuperAdmin();
    }

    public function deleteAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    /** Link it to an approved record, or say it cannot be added. */
    public function answer(User $user, IngredientRequest $request): bool
    {
        return $user->isSuperAdmin() && $request->isPending();
    }
}
