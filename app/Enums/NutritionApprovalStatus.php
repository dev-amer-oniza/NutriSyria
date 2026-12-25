<?php

namespace App\Enums;

use App\Models\Product;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Where a product's official nutrition values stand, for the brand owner and whoever approves them.
 * Read from a product loaded through withApprovalData(). "Changed" is a change to the recipe
 * itself after the approval (an ingredient added, edited or taken out, the weight, the servings);
 * the dish's name, picture, price or the order of its rows is not (App\Models\Concerns\DatedByTheRecipe).
 */
enum NutritionApprovalStatus: string implements HasColor, HasIcon, HasLabel
{
    case NoRecipe = 'no_recipe';
    case ChangesRequested = 'changes_requested';
    case Awaiting = 'awaiting';
    case Changed = 'changed';
    case Approved = 'approved';

    /**
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    public static function withApprovalData(Builder $query): Builder
    {
        return $query
            ->with('recipe')
            ->withCount('recipeIngredients')
            ->withExists('nutrientValues as has_official_values')
            ->withExists(['reviewNotes as has_open_notes' => fn (Builder $q) => $q->whereNull('resolved_at')])
            ->withMax('recipeIngredients as ingredients_changed_at', 'product_recipe_ingredients.updated_at');
    }

    /**
     * Those with a recipe and no official values for it as it is now: never approved, or changed
     * since. The same reading as of(), in the query.
     *
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    public static function whereNotOfficial(Builder $query): Builder
    {
        $changed = fn (Builder $recipe) => $recipe
            ->whereNotNull('product_recipes.nutrition_approved_at')
            ->where(fn (Builder $q) => $q
                ->whereColumn('product_recipes.updated_at', '>', 'product_recipes.nutrition_approved_at')
                ->orWhereExists(fn ($line) => $line->selectRaw('1')
                    ->from('product_recipe_ingredients')
                    ->whereColumn('product_recipe_ingredients.product_recipe_id', 'product_recipes.id')
                    ->whereColumn('product_recipe_ingredients.updated_at', '>', 'product_recipes.nutrition_approved_at')));

        return $query
            ->has('recipeIngredients')
            ->where(fn (Builder $q) => $q->doesntHave('nutrientValues')->orWhereHas('recipe', $changed));
    }

    /**
     * Those that need whoever approves them now (needsReview): one with an open note is its
     * restaurant's turn.
     *
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    public static function whereWaiting(Builder $query): Builder
    {
        return self::whereNotOfficial($query)->whereDoesntHave('reviewNotes', fn (Builder $note) => $note->whereNull('resolved_at'));
    }

    public static function of(Product $product): self
    {
        // Whoever approves it asked for a change: the brand owner's turn, whatever else holds.
        if ($product->has_open_notes) {
            return self::ChangesRequested;
        }
        if ((int) $product->recipe_ingredients_count === 0) {
            return self::NoRecipe;
        }
        if (! $product->has_official_values) {
            return self::Awaiting;
        }

        $approvedAt = $product->recipe?->nutrition_approved_at;
        $changedAt = $product->ingredients_changed_at ? Carbon::parse($product->ingredients_changed_at) : null;
        $recipeChangedAt = $product->recipe?->updated_at;
        $lastChange = collect([$changedAt, $recipeChangedAt])->filter()->max();

        return $approvedAt && $lastChange && $lastChange->gt($approvedAt) ? self::Changed : self::Approved;
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::NoRecipe => 'بلا وصفة',
            self::ChangesRequested => 'مطلوب تعديل',
            self::Awaiting => 'ينتظر الاعتماد',
            self::Changed => 'تغيّرت الوصفة بعد الاعتماد',
            self::Approved => 'قيم رسمية معتمدة',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::NoRecipe => 'gray',
            self::ChangesRequested => 'danger',
            self::Awaiting, self::Changed => 'warning',
            self::Approved => 'success',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::NoRecipe => Heroicon::OutlinedMinusCircle,
            self::ChangesRequested => Heroicon::OutlinedChatBubbleLeftEllipsis,
            self::Awaiting => Heroicon::OutlinedClock,
            self::Changed => Heroicon::OutlinedExclamationTriangle,
            self::Approved => Heroicon::OutlinedCheckBadge,
        };
    }

    /** Needs whoever approves it: nothing approved yet, or the recipe moved on since. */
    public function needsReview(): bool
    {
        return $this === self::Awaiting || $this === self::Changed;
    }
}
