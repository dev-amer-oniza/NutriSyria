<?php

namespace App\Models;

use App\Data\Nutrition\MealFacts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A meal of the person's own from the calculator ("وجباتي"). Changed only through
 * App\Services\Calculator\SavedMeals, so nothing here is fillable.
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property array{from: ?int, lines: list<array<string, mixed>>, servings: float, weight_after: ?float} $recipe
 * @property array<string, float> $nutrients
 * @property string|null $serving_grams
 * @property string|null $photo_path
 * @property Carbon|null $updated_at
 * @property-read User $user
 */
class SavedMeal extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'recipe' => 'array',
            'nutrients' => 'array',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** One serving as last analysed, as "أكلتها" and the cards read a meal. */
    public function facts(): MealFacts
    {
        return new MealFacts(
            id: 0,
            name: $this->name,
            brand: 'وجباتي',
            description: null,
            servingGrams: $this->serving_grams !== null ? (float) $this->serving_grams : null,
            nutrients: array_map('floatval', $this->nutrients),
            verification: 'calculated',
            image: null,
            ownRecipe: true,
        );
    }

    public function amount(string $code): ?float
    {
        return isset($this->nutrients[$code]) ? (float) $this->nutrients[$code] : null;
    }
}
