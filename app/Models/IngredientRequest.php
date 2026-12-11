<?php

namespace App\Models;

use App\Enums\FoodRequestStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An ingredient someone could not find in the meal calculator, sent to the team with what they
 * know of it. Changed only through App\Services\Calculator\IngredientRequests, so nothing here
 * is fillable.
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $name_key
 * @property string|null $details
 * @property FoodRequestStatus $status
 * @property int|null $food_source_record_id
 * @property string|null $admin_note
 * @property Carbon|null $resolved_at
 * @property Carbon|null $created_at
 * @property-read User $user
 * @property-read FoodSourceRecord|null $record
 */
class IngredientRequest extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'status' => FoodRequestStatus::class,
            'resolved_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The approved record it became, once added.
     *
     * @return BelongsTo<FoodSourceRecord, $this>
     */
    public function record(): BelongsTo
    {
        return $this->belongsTo(FoodSourceRecord::class, 'food_source_record_id');
    }

    public function isPending(): bool
    {
        return $this->status === FoodRequestStatus::Pending;
    }
}
