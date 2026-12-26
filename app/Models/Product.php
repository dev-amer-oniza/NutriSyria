<?php

namespace App\Models;

use App\Models\Contracts\RefusesDeletion;
use App\Support\ArabicCount;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int|null $price one serving's price in new Syrian pounds (App\Support\SyrianPounds)
 * @property list<string>|null $allergens App\Enums\Allergen values it holds; null until somebody answered, [] for none
 */
class Product extends Model implements RefusesDeletion
{
    protected $fillable = ['brand_id', 'category_id', 'name', 'img', 'description', 'price', 'is_active', 'eaten_with_bread', 'allergens'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'eaten_with_bread' => 'boolean', 'price' => 'integer', 'allergens' => 'array'];
    }

    /** @return BelongsTo<Brand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /**
     * What keeps the public from seeing it, approved or not: its own switch («ظاهر بالموقع»), or
     * its restaurant's. Null when both are on.
     *
     * @return 'product'|'brand'|null
     */
    public function hiddenBy(): ?string
    {
        return match (true) {
            $this->is_active === false => 'product',
            $this->loadMissing('brand')->brand?->is_active === false => 'brand',
            default => null,
        };
    }

    /**
     * The preparations it is an ingredient of (صوص الكرانولا), one line each time.
     *
     * @return HasMany<PreparationIngredient, $this>
     */
    public function preparationLines(): HasMany
    {
        return $this->hasMany(PreparationIngredient::class);
    }

    /** «كرانولا» مستعمل بتحضير: صوص الكرانولا; null when no preparation is made of it. */
    public function usedInPreparations(): ?string
    {
        $names = Preparation::query()->whereIn('id', $this->preparationLines()->select('preparation_id'))->orderBy('name')->pluck('name');

        return $names->isEmpty() ? null
            : "«{$this->name}» مستعمل ".($names->count() === 1 ? 'بتحضير: ' : 'بتحضيرات: ').ArabicCount::names($names);
    }

    /** Why it cannot be deleted now: a preparation is made of it (as the owner's decision 2a). */
    public function deletionBlocker(): ?string
    {
        return ($used = $this->usedInPreparations()) === null ? null : "{$used}. شيله من مكوّناته أول، بعدين احذفه.";
    }

    /** The menu section it sits in, if any (one of its own brand's). */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    /** A dish of the platform's own kitchen, not a restaurant's product. */
    public function isPlatform(): bool
    {
        return (bool) $this->loadMissing('brand')->brand?->is_platform;
    }

    /** @return HasOne<ProductRecipe, $this> */
    public function recipe(): HasOne
    {
        return $this->hasOne(ProductRecipe::class);
    }

    /** اسم بديل: Filament يخمّن هذا الاسم أحياناً من ProductRecipe مباشرة. */
    public function productRecipes(): HasOne
    {
        return $this->recipe();
    }

    /** The calculated nutrition of this product (one row per nutrient), same shape as a food's. */
    public function nutrientValues(): HasMany
    {
        return $this->hasMany(FoodNutrientValue::class);
    }

    /** True once this product's nutrition has actually been calculated and stored. */
    protected function isAnalyzed(): Attribute
    {
        return Attribute::make(get: fn () => $this->nutrientValues()->exists());
    }

    public function recipeIngredients(): HasManyThrough
    {
        return $this->hasManyThrough(
            ProductRecipeIngredient::class,
            ProductRecipe::class,
            'product_id',        // العمود في product_recipes الذي يشير لهذا المنتج
            'product_recipe_id', // العمود في product_recipe_ingredients الذي يشير للوصفة
        );
    }

    /**
     * The nutritionist's notes on this product's analysis, newest first.
     *
     * @return HasMany<ProductReviewNote, $this>
     */
    public function reviewNotes(): HasMany
    {
        return $this->hasMany(ProductReviewNote::class)->latest();
    }
}
