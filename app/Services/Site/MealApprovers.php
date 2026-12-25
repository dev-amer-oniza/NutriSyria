<?php

namespace App\Services\Site;

use App\Auth\Access;
use App\Data\Nutrition\MealFacts;
use App\Data\Site\MealApprover;
use App\Models\User;
use App\Services\Brands\BrandNutritionist;

/**
 * Who a meal's page names as having approved its values: a nutritionist, by name (the owner's
 * decisions 3a 13a). Approved by the reviewer, by an account since deleted or no longer a
 * nutritionist, or a dish of the platform's kitchen: nobody is named.
 *
 * Read when the page is opened, not kept in the site's cache: a link that ends, a profile that is
 * hidden or a role that changes shows at once, with nothing to clear.
 */
class MealApprovers
{
    /** Whether what this person approves carries their name: the panel tells them before they press. */
    public static function names(User $user): bool
    {
        return $user->hasRole(Access::NUTRITIONIST);
    }

    public function of(MealFacts $meal): ?MealApprover
    {
        if ($meal->platform || $meal->approvedBy === null) {
            return null;
        }

        $user = User::query()->with(['roles', 'nutritionistProfile'])->find($meal->approvedBy);
        if (! $user instanceof User || ! self::names($user)) {
            return null;
        }
        // The profile asks its account whether it may be listed: the one already read.
        $profile = $user->nutritionistProfile?->setRelation('user', $user);

        return new MealApprover(
            name: BrandNutritionist::nameOf($user),
            url: $profile?->isListed() ? route('site.nutritionists.show', $profile) : null,
            worksThere: $user->reviewsBrand($meal->brandId),
        );
    }
}
