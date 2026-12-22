<?php

namespace App\Models;

use App\Enums\MealSource;
use App\Enums\MealType;
use App\Enums\ServingUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * One thing a person ate on one day, with the values it had then (App\Services\Daily\DailyLog;
 * nothing fillable). Values are null for a dish they asked us to add: it is shown, not counted.
 * A removed line stays, hidden, until the person's next removal, to be brought back ("تراجع").
 *
 * @property int $id
 * @property int $user_id
 * @property Carbon $eaten_on
 * @property Carbon $eaten_at
 * @property MealType $meal_type
 * @property int|null $product_id
 * @property int|null $food_request_id
 * @property MealSource|null $source
 * @property ServingUnit|null $serving_unit
 * @property string $name
 * @property float $amount
 * @property bool $per_100g
 * @property float|null $energy_kcal
 * @property float|null $protein_g
 * @property float|null $carbohydrate_g
 * @property float|null $fat_g
 */
class MealLog extends Model
{
    use SoftDeletes;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'eaten_on' => 'date',
            'eaten_at' => 'datetime',
            'meal_type' => MealType::class,
            'source' => MealSource::class,
            'amount' => 'float',
            'per_100g' => 'boolean',
            'serving_unit' => ServingUnit::class,
            'energy_kcal' => 'float',
            'protein_g' => 'float',
            'carbohydrate_g' => 'float',
            'fat_g' => 'float',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Logged on the day it was eaten: its hour means something (a past day's does not). */
    public function loggedThatDay(): bool
    {
        return $this->eaten_at->copy()->setTimezone(config('site.daily.timezone'))->toDateString() === $this->eaten_on->toDateString();
    }

    public function counted(): bool
    {
        return $this->energy_kcal !== null;
    }
}
