<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One free trial of the meal calculator: its first analysis and the edits after it. Changed only
 * through App\Services\Calculator\CalculatorTrials, so nothing here is fillable.
 *
 * @property int $id
 * @property int $user_id
 * @property int $analyses
 * @property Carbon|null $created_at
 * @property-read User $user
 */
class CalculatorTrial extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['analyses' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
