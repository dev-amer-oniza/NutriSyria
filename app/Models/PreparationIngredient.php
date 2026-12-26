<?php

namespace App\Models;

use App\Models\Concerns\DatedByTheRecipe;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a preparation, written like a product line: a food (approved records only), or one of
 * the brand's own products (كرانولا بالجوز), weighed in grams.
 */
class PreparationIngredient extends Model
{
    use DatedByTheRecipe;

    protected $fillable = ['preparation_id', 'food_source_record_id', 'product_id', 'measure_unit_id', 'food_portion_id', 'amount', 'sort_order'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4', 'sort_order' => 'integer'];
    }

    protected function besideTheRecipe(): array
    {
        return ['sort_order'];
    }

    /** @return BelongsTo<Preparation, $this> */
    public function preparation(): BelongsTo
    {
        return $this->belongsTo(Preparation::class);
    }

    /** @return BelongsTo<FoodSourceRecord, $this> */
    public function ingredientRecord(): BelongsTo
    {
        return $this->belongsTo(FoodSourceRecord::class, 'food_source_record_id');
    }

    /**
     * The brand's own product on this line, instead of a food record.
     *
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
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
