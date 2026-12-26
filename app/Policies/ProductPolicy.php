<?php

namespace App\Policies;

use App\Auth\Access;
use App\Models\Product;
use App\Models\User;
use App\Policies\Concerns\DeniesByDefault;

/**
 * Products follow their brand: a brand owner manages the products of their own brands. The
 * reviewer sees every product (to review it) but changes none, and approves the official
 * nutrition values; a nutritionist linked to a client does the same for that client's products
 * only (BrandNutritionist). The admin manages restaurants, not their recipes:
 * no product is theirs to see (the owner's decisions 1a 2a). The one exception is the
 * platform's own kitchen ("المطبخ السوري"): its dishes belong to whoever runs the kitchen (the
 * admin, or a role given «إدارة المطبخ السوري»), approved with no review (its pages are the
 * kitchen cluster's).
 */
class ProductPolicy
{
    use DeniesByDefault;

    public function viewAny(User $user): bool
    {
        return $this->browsesMenus($user)
            || (! $user->isSuperAdmin() && ($user->readsAllProducts() || $user->reviewedBrandIds() !== []));
    }

    /**
     * The restaurant side as a whole: the products' list, their sections and preparations. Not for
     * whoever approves recipes and manages none: «اعتماد الوصفات» already lists every recipe they
     * answer for, and a second list of the same dishes only made them choose (the owner's decision).
     * They still open any product, and a preparation from its recipe.
     */
    public function browsesMenus(User $user): bool
    {
        if ($user->isSuperAdmin()) {
            return false;
        }

        return $user->allows(Access::BRANDS_MANAGE_ALL)
            || $user->allows(Access::BRANDS_MANAGE_OWN)
            || ($user->allows(Access::PRODUCTS_VIEW_ALL) && ! $user->allows(Access::NUTRITION_APPROVE));
    }

    public function view(User $user, Product $product): bool
    {
        if ($product->isPlatform()) {
            return $user->managesKitchen();
        }
        if ($user->isSuperAdmin()) {
            return false;
        }

        return $user->readsAllProducts() || $user->reviewsBrand($product->brand_id) || $this->update($user, $product);
    }

    public function create(User $user): bool
    {
        // Which brand it goes to is checked by the form (only the user's own brands).
        if ($user->isSuperAdmin()) {
            return false;
        }

        return $user->allows(Access::BRANDS_MANAGE_ALL) || $user->allows(Access::BRANDS_MANAGE_OWN);
    }

    public function update(User $user, Product $product): bool
    {
        if ($product->isPlatform()) {
            return $user->managesKitchen();
        }
        if ($user->isSuperAdmin()) {
            return false;
        }

        return $user->allows(Access::BRANDS_MANAGE_ALL)
            || ($user->allows(Access::BRANDS_MANAGE_OWN) && $user->managesBrand($product->brand_id));
    }

    public function delete(User $user, Product $product): bool
    {
        return $this->update($user, $product);
    }

    public function deleteAny(User $user): bool
    {
        // Bulk delete: the table only lists the user's own products.
        return $this->create($user);
    }

    /** Save the analysis as the product's official nutrition values. */
    public function approveNutrition(User $user, Product $product): bool
    {
        // The kitchen's dishes are approved by whoever runs the kitchen, with no review.
        if ($product->isPlatform()) {
            return $user->managesKitchen();
        }

        return ($user->allows(Access::NUTRITION_APPROVE) || $user->reviewsBrand($product->brand_id)) && $this->view($user, $product);
    }

    /** Send the brand owner a note about the analysis: whoever may approve it (no review for the kitchen). */
    public function sendReviewNote(User $user, Product $product): bool
    {
        return ! $product->isPlatform() && $this->approveNutrition($user, $product);
    }

    /** Mark a note as fixed: whoever may change the product (its brand owner). */
    public function resolveReviewNote(User $user, Product $product): bool
    {
        return ! $product->isPlatform() && $this->update($user, $product);
    }
}
