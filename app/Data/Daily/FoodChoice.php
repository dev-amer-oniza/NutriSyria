<?php

namespace App\Data\Daily;

use App\Data\Nutrition\MealFacts;
use App\Data\Nutrition\MealFit;
use App\Enums\Allergen;

/**
 * One meal in "المطاعم", judged for the person (null fit while their profile is incomplete). An
 * allergen comes before any grade; a meal whose ingredients were not all checked is never called
 * suitable to someone with an allergy (the owner's decision 1a).
 */
final readonly class FoodChoice
{
    /** @param  list<string>  $allergens  the person's own that it holds, by name */
    public function __construct(
        public MealFacts $meal,
        public ?MealFit $fit,
        public array $allergens = [],
    ) {}

    /** @param  list<string>  $avoid  the person's Allergen values */
    public static function of(MealFacts $meal, ?MealFit $fit, array $avoid): self
    {
        return new self($meal, $fit, array_values(array_map(
            fn (string $a) => Allergen::tryFrom($a)?->label() ?? $a,
            array_intersect($avoid, $meal->allergens),
        )));
    }

    /** The person has an allergy, and not all it holds was checked. */
    public function unchecked(): bool
    {
        return ! $this->allergens && $this->fit?->caution !== null;
    }

    /** For "الأنسب إلك": 4 … 2, not checked under them, then "not now", an allergen last. */
    public function rank(): float
    {
        return match (true) {
            $this->allergens !== [] => 0.0,
            $this->unchecked() => min(1.5, (float) $this->fit->level),
            default => (float) ($this->fit->level ?? 0),
        };
    }

    /** Suits very well or in moderation, and safe as far as we know. */
    public function suits(): bool
    {
        return $this->rank() >= 3;
    }
}
