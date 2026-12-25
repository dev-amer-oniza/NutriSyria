<?php

namespace App\Models;

use App\Models\Concerns\DatedByTheRecipe;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a product recipe: a food record from the central database, or one of the
 * brand's own preparations (made of such records) — never raw numbers of its own.
 * Same shape as RecipeIngredient; see that class for the amount/food_form_id notes.
 */
class ProductRecipeIngredient extends Model
{
    use DatedByTheRecipe;

    protected $fillable = [
        'product_recipe_id', 'food_source_record_id', 'preparation_id', 'food_form_id', 'measure_unit_id',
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
