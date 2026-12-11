<?php

namespace App\Services\Calculator;

use App\Auth\Access;
use App\Data\Calculator\TrialStatus;
use App\Exceptions\CalculatorTrialsUsedUp;
use App\Models\CalculatorTrial;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The meal calculator's free trials (the owner's decisions): config('site.calculator.free_trials')
 * trials, each one analysis and up to 'edits_per_trial' edits of it. Counted here, on the server,
 * never in the browser. Changing every ingredient is still an edit, so a trial cannot become
 * endless: at most free_trials × (1 + edits_per_trial) analyses in all.
 *
 * The page names the trial its last analysis went to; an analysis naming an open trial is an
 * edit of it, anything else starts a new trial. Nutritionists and admins have no limit.
 */
class CalculatorTrials
{
    public function unlimited(User $user): bool
    {
        return $user->isSuperAdmin() || $user->allows(Access::CONSULTATIONS_PROVIDE);
    }

    /** Before any analysis on the page: how many trials are left (one query). */
    public function status(User $user): TrialStatus
    {
        if ($this->unlimited($user)) {
            return new TrialStatus(unlimited: true);
        }

        return new TrialStatus(unlimited: false, trialsLeft: $this->left($this->started($user)));
    }

    /**
     * Counts one analysis: an edit of $trialId while it has edits left, else a new trial.
     *
     * @throws CalculatorTrialsUsedUp when neither is possible
     */
    public function spend(User $user, ?int $trialId): TrialStatus
    {
        if ($this->unlimited($user)) {
            return new TrialStatus(unlimited: true);
        }

        $max = 1 + $this->edits();

        return DB::transaction(function () use ($user, $trialId, $max): TrialStatus {
            // One analysis at a time per person, so two quick ones cannot both start the last trial.
            User::query()->whereKey($user->getKey())->lockForUpdate()->first();
            $started = $this->started($user);

            $edited = $trialId !== null && CalculatorTrial::query()
                ->whereKey($trialId)->where('user_id', $user->getKey())->where('analyses', '<', $max)
                ->increment('analyses') === 1;
            if ($edited) {
                $analyses = (int) CalculatorTrial::query()->whereKey($trialId)->value('analyses');

                return new TrialStatus(false, $this->left($started), $trialId, $max - $analyses);
            }

            if ($this->left($started) === 0) {
                throw new CalculatorTrialsUsedUp;
            }

            $trial = new CalculatorTrial;
            $trial->forceFill(['user_id' => $user->getKey(), 'analyses' => 1])->save();

            return new TrialStatus(false, $this->left($started + 1), (int) $trial->getKey(), $max - 1);
        });
    }

    /** "أكلتها" after an analysis: only for a meal this person analysed in one of their trials. */
    public function owns(User $user, ?int $trialId): bool
    {
        return $this->unlimited($user) || ($trialId !== null
            && CalculatorTrial::query()->whereKey($trialId)->where('user_id', $user->getKey())->exists());
    }

    private function started(User $user): int
    {
        return CalculatorTrial::query()->where('user_id', $user->getKey())->count();
    }

    private function left(int $started): int
    {
        return max(0, (int) config('site.calculator.free_trials') - $started);
    }

    private function edits(): int
    {
        return (int) config('site.calculator.edits_per_trial');
    }
}
