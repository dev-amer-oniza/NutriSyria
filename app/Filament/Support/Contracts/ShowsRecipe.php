<?php

namespace App\Filament\Support\Contracts;

use App\Data\Nutrition\PreviewedRecipe;

/** A page that holds a recipe with its live numbers (ShowsRecipeNumbers), as RecipeSections reads it. */
interface ShowsRecipe
{
    public function preview(): PreviewedRecipe;

    /** @return array<int|string, array<string, mixed>> the restaurant's preparations in the saved recipe, by id */
    public function preparations(): array;

    public function openNotes(): int;
}
