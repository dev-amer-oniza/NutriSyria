<?php

namespace App\Data\Nutrition;

/**
 * One row of a recipe with what it gives to one unit sold (RecipeBreakdown). What the brand made
 * itself (a preparation, or another of its products) is one row too, and carries its own foods.
 * Its amounts are not rounded: whoever shows them does it, once.
 */
final readonly class IngredientShare
{
    /**
     * @param  ?float  $grams  of it in one unit sold; null when it cannot be weighed
     * @param  ?float  $rawGrams  something it made that is cooked down: its foods weigh this before
     * @param  ?string  $problem  why it cannot be weighed: it then counts for nothing
     * @param  array<string, ?float>  $amounts  by nutrient code; null: no approved source gives it
     * @param  array<string, true>  $partial  something it made, some of whose foods lack that value: at least this much
     * @param  array<string, string>  $filled  by nutrient code, not from its own source: the source it was taken from, or "" for calories worked out from its macros
     * @param  list<self>  $foods  what it made is made of
     * @param  bool  $product  another of the brand's own products: its foods are its recipe's
     */
    public function __construct(
        public string $name,
        public ?string $form,
        public ?string $source,
        public ?float $grams,
        public ?float $rawGrams,
        public ?string $problem,
        public bool $after,
        public bool $preparation,
        public array $amounts,
        public array $partial,
        public array $filled,
        public array $foods = [],
        public bool $product = false,
    ) {}
}
