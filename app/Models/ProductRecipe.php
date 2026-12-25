<?php

namespace App\Models;

use App\Enums\RecipeStatus;
use App\Enums\ServingUnit;
use App\Models\Concerns\DatedByTheRecipe;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $product_id
 * @property float|null $servings
 * @property ServingUnit $serving_unit what one serving is (plate, box, piece…)
 * @property string|null $weight_before_cooking_g
 * @property string|null $weight_after_cooking_g
 * @property Carbon|null $nutrition_approved_at
 * @property string|null $review_requested_at when the nutritionists were last told it waits for them
 * @property array<string, list<array{label: string, amount: float, after: bool}>>|null $contributions what each ingredient brings to the whole recipe (step 4)
 * @property array<string, mixed>|null $approved_recipe the recipe as it was approved (App\Services\Nutrition\RecipeSnapshots)
 *
 * A brand's product recipe. Mirrors Recipe, but belongs to a Product instead of a
 * FoodSourceRecord — the product is a commercial item, not a general food.
 */
class ProductRecipe extends Model
{
    use DatedByTheRecipe;

    protected $fillable = [
        'product_id', 'servings', 'weight_before_cooking_g',
        'weight_after_cooking_g', 'status', 'notes', 'serving_unit',
    ];

    protected function casts(): array
    {
        return [
            'servings' => 'float',
            'serving_unit' => ServingUnit::class,
            'weight_before_cooking_g' => 'decimal:2',
            'weight_after_cooking_g' => 'decimal:2',
            'status' => RecipeStatus::class,
            'nutrition_approved_at' => 'datetime',
            'contributions' => 'array',
            'approved_recipe' => 'array',
        ];
    }

    protected function besideTheRecipe(): array
    {
        return ['serving_unit', 'status', 'notes'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return HasMany<ProductRecipeIngredient, $this> */
    public function ingredients(): HasMany
    {
        return $this->hasMany(ProductRecipeIngredient::class)->orderBy('sort_order');
    }

    /** Who saved the current official nutrition values (set by RecipeAnalysisService::approve). */
    public function nutritionApprovedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'nutrition_approved_by');
    }
}
