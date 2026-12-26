<?php

namespace App\Filament\Support\Contracts;

use App\Data\Nutrition\PreviewedRecipe;
use App\Data\Nutrition\RecipeReview;

/** A page that holds a recipe with its live numbers (ShowsRecipeNumbers), as RecipeSections reads it. */
interface ShowsRecipe
{
    /** The recipe as it is typed now. */
    public function preview(): PreviewedRecipe;

    /** False on a new dish nothing was written of yet: nothing to call missing. */
    public function recipeBegun(): bool;

    /** The recipe as it is saved: where it stands, and what it was approved with. Null on a new dish. */
    public function review(): ?RecipeReview;

    /** @return array<int|string, array<string, mixed>> the restaurant's preparations in the saved recipe, by id */
    public function preparations(): array;

    /** Where this reader corrects a preparation, or null when it is not theirs to. */
    public function preparationUrl(int $id): ?string;

    /** @return array<string, array{holds: list<string>|null, left: bool}> what the brand's own products inside the dish are said to hold, by name */
    public function allergensInside(): array;

    public function openNotes(): int;
}
