<?php

namespace App\Filament\Resources\RecipeReviews\Schemas;

use App\Filament\Resources\RecipeReviews\Pages\EditRecipeReview;
use App\Filament\Support\RecipeSections;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

/**
 * One recipe for whoever approves it, in the owner's order: where it stands, what each ingredient
 * gives, then the recipe's parts one at a time (RecipeSections).
 */
final class RecipeReviewForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                View::make('filament.resources.recipe-reviews.status')
                    ->viewData(fn (EditRecipeReview $livewire) => ['review' => $livewire->review(), 'preview' => $livewire->preview(),
                        'madeTab' => RecipeSections::madeLabel($livewire->made())]),
                RecipeSections::breakdown(),
                RecipeSections::tabs(),
            ]);
    }
}
