<?php

namespace App\Models;

use App\Enums\SubscriptionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One receipt sent for the meal calculator's subscription, and what became of it. Changed only
 * through App\Services\Calculator\CalculatorSubscriptions, so nothing here is fillable.
 *
 * @property int $id
 * @property int $user_id
 * @property SubscriptionStatus $status
 * @property string|null $receipt_path
 * @property string|null $receipt_mime
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $reject_reason
 * @property Carbon|null $reminded_soon_at
 * @property Carbon|null $reminded_end_at
 * @property Carbon|null $created_at
 * @property-read User $user
 * @property-read User|null $reviewer
 */
class CalculatorSubscription extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'status' => SubscriptionStatus::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'reminded_soon_at' => 'datetime',
            'reminded_end_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isPending(): bool
    {
        return $this->status === SubscriptionStatus::Pending;
    }

    public function isPdf(): bool
    {
        return $this->receipt_mime === 'application/pdf';
    }
}
