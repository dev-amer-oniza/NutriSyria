<?php

namespace App\Data\Nutrition;

/**
 * A person's own meal from "حاسبة الوجبات", analysed and never stored: the values of one of
 * their servings, our kitchen dish beside them when they started from one, and how it suits them.
 */
final readonly class CustomRecipeResult
{
    /** They wrote their meal's cooked weight. */
    public const WEIGHED = 'weighed';

    /** Not weighed, started from a kitchen dish: their ingredients lose in cooking what ours lose. */
    public const FROM_OURS = 'ours';

    /** Not weighed, started blank: the servings share the ingredients' own weight (the owner's decision 3a). */
    public const FROM_INGREDIENTS = 'ingredients';

    /**
     * @param  list<array{label: string, problem: ?string}>  $unconverted  lines left out: no grams, so not counted as zero
     */
    public function __construct(
        /** Their meal, per one of their servings. */
        public MealFacts $meal,
        /** Our approved kitchen dish they started from, for the comparison; null for a blank meal. */
        public ?MealFacts $original,
        /** Where the cooked weight came from: one of WEIGHED, FROM_OURS, FROM_INGREDIENTS. */
        public string $weightBasis,
        public float $weightAfterCookingG,
        public array $unconverted = [],
        public ?MealFit $fit = null,
        /** @var list<MealSuggestion> what would help their own meal more (step 6, 3a) */
        public array $suggestions = [],
        /** The level our recipe gets for them, to say what it was ("كانت: …"). */
        public ?int $originalLevel = null,
    ) {}

    public function weighed(): bool
    {
        return $this->weightBasis === self::WEIGHED;
    }
}
