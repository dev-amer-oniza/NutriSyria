<?php

namespace App\Http\Requests\Profile;

use Illuminate\Support\Arr;

/** "يومك" or "الرياضة" alone on "ملفي": the activity step's own rules, for that question only. */
class ActivityPartRequest extends ActivityStepRequest
{
    /** What each part saves (UserProfileService::saveActivity). */
    public const PARTS = ['day' => ['daily_life', 'work_days'], 'sport' => ['exercises', 'training_days']];

    public function rules(): array
    {
        $day = ['daily_life', 'work_days'];

        return $this->route('part') === 'day'
            ? Arr::only(parent::rules(), $day)
            : Arr::except(parent::rules(), [...$day, 'goal']);
    }

    public function activity(): array
    {
        return Arr::only(parent::activity(), $this->fields());
    }

    /** @return list<string> */
    public function fields(): array
    {
        return self::PARTS[$this->route('part')];
    }
}
