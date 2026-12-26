<?php

namespace App\Models;

use App\Models\Concerns\DatedByTheRecipe;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a product recipe: a food record from the central database, or something the brand
 * makes of such records (one of its preparations, or another of its products), never raw numbers
 * of its own.
 * Same shape as RecipeIngredient; see that class for the amount/food_form_id notes.
 */
class ProductRecipeIngredient extends Model
{
    use DatedByTheRecipe;

    protected $fillable = [
        'product_recipe_id', 'food_source_record_id', 'preparation_id', 'ingredient_product_id', 'food_form_id', 'measure_unit_id',
        'food_portion_id', 'amount', 'is_added_after_cooking', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'is_added_after_cooking' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    protected function besideTheRecipe(): array
    {
        return ['sort_order'];
    }

    /**
     * The lines that hold any of these, themselves.
     *
     * @param  Builder<self>  $query
     * @param  list<int>  $preparationIds
     * @param  list<int>  $productIds
     */
    #[Scope]
    protected function madeWith(Builder $query, array $preparationIds, array $productIds): void
    {
        $query->where(fn (Builder $line) => $line->whereIn('preparation_id', $preparationIds)->orWhereIn('ingredient_product_id', $productIds));
    }

    public function productRecipe(): BelongsTo
    {
        return $this->belongsTo(ProductRecipe::class);
    }

    /** @return BelongsTo<FoodSourceRecord, $this> */
    public function ingredientRecord(): BelongsTo
    {
        return $this->belongsTo(FoodSourceRecord::class, 'food_source_record_id');
    }

    /**
     * The brand's own preparation on this line, instead of a food record (كريمة تمر).
     *
     * @return BelongsTo<Preparation, $this>
     */
    public function preparation(): BelongsTo
    {
        return $this->belongsTo(Preparation::class);
    }

    /**
     * Another of the brand's own products on this line, instead of a food record (كرانولا بالجوز).
     *
     * @return BelongsTo<Product, $this>
     */
    public function ingredientProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function foodForm(): BelongsTo
    {
        return $this->belongsTo(FoodForm::class);
    }

    /** @return BelongsTo<MeasureUnit, $this> */
    public function measureUnit(): BelongsTo
    {
        return $this->belongsTo(MeasureUnit::class);
    }

    /**
     * The portion size picked on this line ("large"); null = the usual portion rules.
     *
     * @return BelongsTo<FoodPortion, $this>
     */
    public function foodPortion(): BelongsTo
    {
        return $this->belongsTo(FoodPortion::class);
    }
}
