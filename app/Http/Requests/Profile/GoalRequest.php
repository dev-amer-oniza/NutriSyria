<?php

namespace App\Http\Requests\Profile;

use App\Enums\Goal;
use App\Http\Requests\Daily\GoalWeightRequest;
use Illuminate\Validation\Rule;

/** The goal on "ملفي", with the weight they are heading for (optional; none when keeping their weight). */
class GoalRequest extends GoalWeightRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        if ($this->goal() === Goal::Maintain) {
            $this->merge(['goal_weight_kg' => null]);
        }
    }

    public function rules(): array
    {
        return ['goal' => ['required', Rule::enum(Goal::class)], ...parent::rules()];
    }

    public function goal(): ?Goal
    {
        return Goal::tryFrom((string) $this->string('goal'));
    }

    public function attributes(): array
    {
        return ['goal' => 'الهدف'];
    }
}
