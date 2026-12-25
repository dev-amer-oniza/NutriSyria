<?php

namespace App\Data\Nutrition;

use App\Enums\NutritionApprovalStatus;

/** What a preparation being edited does to one meal that uses it (PreparationReviews::impact). */
final readonly class PreparationMeal
{
    /**
     * @param  ?float  $was  calories of one sold unit with the preparation as saved
     * @param  ?float  $now  and as it is being written
     * @param  ?string  $blocker  why the meal could not be approved like this
     */
    public function __construct(
        public string $name,
        public NutritionApprovalStatus $status,
        public ?float $was,
        public ?float $now,
        public ?string $blocker,
    ) {}
}
