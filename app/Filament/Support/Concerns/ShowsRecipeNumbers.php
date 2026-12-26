<?php

namespace App\Filament\Support\Concerns;

use App\Data\Nutrition\PreviewedRecipe;
use App\Data\Nutrition\RecipeReview;
use App\Filament\Clusters\Brands\Resources\Products\Schemas\AllergenField;
use App\Filament\Clusters\Brands\Resources\Products\Schemas\IngredientRows;
use App\Filament\Support\RecipeSections;
use App\Models\Product;
use App\Services\Nutrition\RecipePreview;
use App\Services\Nutrition\RecipeReviews;
use App\Services\Nutrition\RecipeSnapshots;
use Filament\Actions\Action;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Contracts\Support\Htmlable;

/**
 * A page that shows a recipe the owner's way: the dish's picture and name on top, what each
 * ingredient gives (live, as it is typed), its parts behind a bar of tabs (RecipeSections), and the
 * totals in the save bar that stays in reach. For classes that implement ShowsRecipe.
 */
trait ShowsRecipeNumbers
{
    // Worked out once for each drawing of the page, however many of its parts ask.
    private ?PreviewedRecipe $preview = null;

    private ?RecipeReview $review = null;

    /** @var array<int|string, array<string, mixed>>|null */
    private ?array $preparations = null;

    private ?int $openNotes = null;

    #[Unexposed]
    public function preview(): PreviewedRecipe
    {
        return $this->preview ??= app(RecipePreview::class)->of(
            $this->data['recipe'] ?? null, IngredientRows::preparationBrand($this), AllergenField::answer($this->data['allergens'] ?? null) === null,
        );
    }

    #[Unexposed]
    public function recipeBegun(): bool
    {
        return $this->dish() !== null || $this->preview()->draft->lines !== [] || $this->preview()->unfinished > 0;
    }

    #[Unexposed]
    public function review(): ?RecipeReview
    {
        return $this->review ??= ($dish = $this->dish()) ? app(RecipeReviews::class)->one($dish) : null;
    }

    #[Unexposed]
    public function preparations(): array
    {
        return $this->preparations ??= ($dish = $this->dish()) ? app(RecipeSnapshots::class)->one($dish)['preparations'] ?? [] : [];
    }

    #[Unexposed]
    public function preparationUrl(int $id): ?string
    {
        return null;
    }

    #[Unexposed]
    public function openNotes(): int
    {
        return $this->openNotes ??= (int) $this->dish()?->reviewNotes()->open()->count();
    }

    #[Unexposed]
    public function renderingShowsRecipeNumbers(): void
    {
        $this->preview = $this->review = $this->preparations = $this->openNotes = null;
    }

    #[Unexposed]
    public function getHeading(): string|Htmlable
    {
        $dish = $this->dish();

        return $dish?->img ? view('filament.recipe.heading', ['dish' => $dish]) : ($dish->name ?? $this->getTitle());
    }

    /** The button above the name is the way back (App\Filament\Support\BackLink). */
    #[Unexposed]
    public function getBreadcrumbs(): array
    {
        return [];
    }

    /** Every save button in reach, however long the recipe. */
    #[Unexposed]
    public function areFormActionsSticky(): bool
    {
        return true;
    }

    /** The totals, beside the save buttons. Not a button: an action is only what that bar is made of. */
    protected function totals(): Action
    {
        return Action::make('totals')->view('filament.recipe.totals');
    }

    /** A save that was not approved, or not made: the part to complete opens by itself. */
    protected function openWhatIsMissing(): void
    {
        $this->preview = null;
        if ($tab = RecipeSections::toComplete($this->preview())) {
            $this->js("document.getElementById('{$tab}')?.dispatchEvent(new CustomEvent('expand'))");
        }
    }

    private function dish(): ?Product
    {
        $record = $this->getRecord();

        return $record instanceof Product && $record->exists ? $record : null;
    }
}
