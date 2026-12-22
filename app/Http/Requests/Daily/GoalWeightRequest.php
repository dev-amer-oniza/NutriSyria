<?php

namespace App\Http\Requests\Daily;

use App\Enums\Goal;
use App\Services\Daily\Weighing;
use Closure;

/**
 * "وزن هدفك" on the day: optional, and left empty takes it off. It must lie the way the person's
 * own goal goes, and losing stops at the healthy weight for their height (config bmi.healthy).
 */
class GoalWeightRequest extends WeightRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['goal_weight_kg' => self::number($this->input('goal_weight_kg'))]);
    }

    public function rules(): array
    {
        $range = config('site.daily.weight_kg');

        return ['goal_weight_kg' => ['nullable', 'numeric', "between:{$range['min']},{$range['max']}",
            function (string $attribute, mixed $value, Closure $fail) {
                $profile = $this->user()->profile;
                $now = app(Weighing::class)->card($this->user())->current;
                $goal = $this->goal();
                if (! $profile?->hasBody() || ! $goal || $goal === Goal::Maintain || $now === null) {
                    $fail('وزن الهدف بيشتغل لما يكون هدفك تنزيل الوزن أو زيادته.');
                } elseif ($goal === Goal::Gain && $value <= $now) {
                    $fail('هدفك زيادة الوزن، فاكتب وزن أعلى من وزنك هلّق.');
                } elseif ($goal === Goal::Lose && $value >= $now) {
                    $fail('هدفك تنزيل الوزن، فاكتب وزن أقل من وزنك هلّق.');
                } elseif ($goal === Goal::Lose && $value < $profile->bmi()->healthyMinKg) {
                    $fail("أقل وزن صحي لطولك {$profile->bmi()->healthyMinKg} كغ، فاختار هدف فوقه.");
                }
            }]];
    }

    /** The goal the weight has to agree with. */
    public function goal(): ?Goal
    {
        return $this->user()->profile?->goal;
    }

    public function messages(): array
    {
        return array_combine(
            ['goal_weight_kg.numeric', 'goal_weight_kg.between'],
            array_values(array_slice(parent::messages(), 1)),
        );
    }

    public function goalKilograms(): ?float
    {
        $kg = $this->validated('goal_weight_kg');

        return $kg === null ? null : (float) $kg;
    }
}
