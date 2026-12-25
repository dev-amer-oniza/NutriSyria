<?php

namespace App\Models;

use App\Enums\FoodSourceStatus;
use App\Models\Contracts\RefusesDeletion;
use App\Support\ArabicCount;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One source's description of one food in one form (e.g. "USDA item 173757 = chickpeas,
 * boiled"). source_type/name/country/priority are NOT columns here: they come from dataSource.
 * The unique (data_source_id, external_ref) pair is the crosswalk a re-import matches against.
 *
 * @property FoodSourceStatus $status
 * @property Carbon|null $reviewed_at
 */
class FoodSourceRecord extends Model implements RefusesDeletion
{
    protected $fillable = [
        'food_id', 'food_form_id', 'data_source_id', 'import_batch_id', 'external_ref',
        'status', 'is_preferred', 'refuse_pct', 'valid_from', 'valid_to',
        'imported_at', 'img', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => FoodSourceStatus::class,
            'is_preferred' => 'boolean',
            'refuse_pct' => 'decimal:2',
            'valid_from' => 'datetime',
            'valid_to' => 'datetime',
            'imported_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Food, $this> */
    public function food(): BelongsTo
    {
        return $this->belongsTo(Food::class);
    }

    /** @return BelongsTo<FoodForm, $this> */
    public function foodForm(): BelongsTo
    {
        return $this->belongsTo(FoodForm::class);
    }

    /** @return BelongsTo<DataSource, $this> */
    public function dataSource(): BelongsTo
    {
        return $this->belongsTo(DataSource::class);
    }

    /** @return BelongsTo<ImportBatch, $this> */
    public function importBatch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class);
    }

    /** @return HasMany<FoodNutrientValue, $this> */
    public function nutrientValues(): HasMany
    {
        return $this->hasMany(FoodNutrientValue::class);
    }

    /** In a recipe: the numbers it gave are official for that meal, so it stays (GuardedDelete). */
    public function deletionBlocker(): ?string
    {
        return self::usedInRecipes([$this->getKey()], $this->loadMissing('food:id,name_ar')->food->name_ar);
    }

    /**
     * How many recipes and preparations are made with any of these records, told as a reason. Counts
     * only: which restaurants' meals they are is not for whoever manages the foods.
     *
     * @param  list<int>  $recordIds
     */
    public static function usedInRecipes(array $recordIds, string $food): ?string
    {
        $count = ProductRecipeIngredient::query()->whereIn('food_source_record_id', $recordIds)->distinct()->count('product_recipe_id')
            + PreparationIngredient::query()->whereIn('food_source_record_id', $recordIds)->distinct()->count('preparation_id');

        return $count === 0 ? null
            : "«{$food}» مستعمل بـ ".ArabicCount::recipes($count).'، وأرقامها مبنية عليه. إذا فيه غلط، عدّل أرقامه بدل ما تحذفه.';
    }

    /** Portions imported specifically for this source record (see food_portions.food_source_record_id). */
    public function portions(): HasMany
    {
        return $this->hasMany(FoodPortion::class);
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', FoodSourceStatus::Active);
    }

    #[Scope]
    protected function pendingReview(Builder $query): void
    {
        $query->where('status', FoodSourceStatus::PendingReview);
    }

    /**
     * Who approved or rejected this record (set by RecordReview).
     *
     * @return BelongsTo<User, $this>
     */
    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
