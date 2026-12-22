<?php

namespace App\Services\Nutrition;

use App\Models\User;
use App\Services\Daily\DailyLog;
use App\Services\Daily\Weighing;
use Illuminate\Contracts\Session\Session;

/**
 * "تراجع" on "ملفي": the last change only, kept in the session as the columns it touched are stored
 * (so allergies stay encrypted). Deleting the health data empties it: that has no way back.
 */
class ProfileUndo
{
    private const KEY = 'profile.undo';

    public const GOAL = ['goal', 'goal_weight_kg', 'goal_start_kg'];

    public const HEALTH = ['allergies', 'health_consent_at', 'completed_at'];

    public function __construct(
        private readonly Session $session,
        private readonly UserProfileService $profiles,
        private readonly Weighing $weighing,
    ) {}

    /** @param  list<string>  $columns  what is about to change */
    public function keep(User $user, array $columns): void
    {
        $stored = $this->profiles->profileOf($user)->getAttributes();

        $this->session->put(self::KEY, [
            'user' => $user->getKey(),
            'columns' => array_replace(array_fill_keys($columns, null), array_intersect_key($stored, array_flip($columns))),
        ]);
    }

    /** Before a weighing: the profile's weight and today's log. */
    public function keepWeight(User $user): void
    {
        $this->keep($user, ['weight_kg']);
        $this->session->put(self::KEY.'.weighing', [DailyLog::now()->toDateString(), $this->weighing->today($user)]);
    }

    public function forget(): void
    {
        $this->session->forget(self::KEY);
    }

    /** @return bool whether there was a change to take back */
    public function back(User $user): bool
    {
        $kept = $this->session->pull(self::KEY);
        $profile = $this->profiles->profileOf($user);
        if (! $kept || $kept['user'] !== $user->getKey() || ! $profile->exists) {
            return false;
        }

        $profile->setRawAttributes([...$profile->getAttributes(), ...$kept['columns']])->save();
        if (isset($kept['weighing'])) {
            $this->weighing->putBack($user, ...$kept['weighing']);
        }

        return true;
    }
}
