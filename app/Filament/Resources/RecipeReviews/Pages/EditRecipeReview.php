<?php

namespace App\Filament\Resources\RecipeReviews\Pages;

use App\Data\Nutrition\Made;
use App\Enums\NutritionApprovalStatus;
use App\Filament\Resources\PreparationReviews\PreparationReviewResource;
use App\Filament\Resources\RecipeReviews\RecipeReviewResource;
use App\Filament\Support\Concerns\HiddenFromAdmin;
use App\Filament\Support\Concerns\SavesRecipe;
use App\Filament\Support\Concerns\ShowsRecipeNumbers;
use App\Filament\Support\Contracts\ShowsRecipe;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Contracts\Support\Htmlable;

/** One recipe as whoever approves it reads it, and edits it when they see fit (the owner's decision 6a). */
class EditRecipeReview extends EditRecord implements ShowsRecipe
{
    use HiddenFromAdmin;
    use SavesRecipe {
        getFormActions as recipeActions;
    }
    use ShowsRecipeNumbers;

    protected static string $resource = RecipeReviewResource::class;

    #[Unexposed]
    public function getTitle(): string
    {
        return (string) $this->product()->name;
    }

    #[Unexposed]
    public function getSubheading(): string|Htmlable
    {
        return RecipeReviewResource::subheading((string) $this->product()->loadMissing('brand')->brand?->name);
    }

    /** A product with no foods yet is not in «اعتماد الوصفات»: there is nothing to correct. */
    #[Unexposed]
    public function madeUrl(string $key): ?string
    {
        if (($product = Made::id(Made::PRODUCT, $key)) !== null) {
            return ($this->made()[$key]['lines'] ?? []) === [] ? null : RecipeReviewResource::getUrl('edit', ['record' => $product]);
        }

        return PreparationReviewResource::getUrl('edit', ['record' => Made::id(Made::PREPARATION, $key), 'meal' => $this->product()->getKey()]);
    }

    /** @return array<Action> */
    protected function getFormActions(): array
    {
        return [...$this->recipeActions(), $this->totals()];
    }

    /** The form reads the recipe and the dish's allergens itself: nothing else of the product is sent to the browser. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return [];
    }

    /** Approved: back to the table, on to the next one. */
    protected function getRedirectUrl(): ?string
    {
        return $this->approving && $this->recipeStatus() === NutritionApprovalStatus::Approved ? RecipeReviewResource::getUrl('index') : null;
    }
}
