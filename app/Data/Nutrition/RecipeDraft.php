<?php

namespace App\Data\Nutrition;

/**
 * A recipe as the analysis reads it (RecipeAnalysisService::analyzeDraft): a product's saved
 * recipe, or one still being written in the panel (RecipePreview).
 *
 * brandId is whose recipe it is: only that brand's preparations are opened, whatever ids the
 * lines carry. A page sends what the browser typed, and another restaurant's preparation must
 * tell it nothing. Null: a recipe with no preparations of its own.
 */
final readonly class RecipeDraft
{
    /** @param  list<RecipeLine>  $lines */
    public function __construct(
        public array $lines,
        public float $servings = 1,
        public ?float $weightBeforeCookingG = null,
        public ?float $weightAfterCookingG = null,
        public ?int $brandId = null,
    ) {}
}
