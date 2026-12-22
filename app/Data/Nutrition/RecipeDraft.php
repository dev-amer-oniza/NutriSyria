<?php

namespace App\Data\Nutrition;

/**
 * A recipe as the analysis reads it (RecipeAnalysisService::analyzeDraft): a product's saved
 * recipe, or one still being written in the panel (RecipePreview).
 */
final readonly class RecipeDraft
{
    /** @param  list<RecipeLine>  $lines */
    public function __construct(
        public array $lines,
        public float $servings = 1,
        public ?float $weightBeforeCookingG = null,
        public ?float $weightAfterCookingG = null,
    ) {}
}
