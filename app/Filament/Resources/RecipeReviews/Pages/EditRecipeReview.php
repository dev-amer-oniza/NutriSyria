<?php

namespace App\Filament\Resources\RecipeReviews\Pages;

use App\Data\Nutrition\RecipeReview;
use App\Enums\NutritionApprovalStatus;
use App\Filament\Resources\RecipeReviews\RecipeReviewResource;
use App\Filament\Support\Concerns\HiddenFromAdmin;
use App\Filament\Support\Concerns\SavesRecipe;
use App\Filament\Support\Concerns\ShowsRecipeNumbers;
use App\Filament\Support\Contracts\ShowsRecipe;
use App\Services\Nutrition\RecipeReviews;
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

    private ?RecipeReview $review = null;

    /** The saved recipe: where it stands, and what it was approved with. Once per drawing of the page. */
    #[Unexposed]
    public function review(): RecipeReview
    {
        return $this->review ??= app(RecipeReviews::class)->one($this->product());
    }

    #[Unexposed]
    public function rendering(): void
    {
        $this->review = null;
    }

    #[Unexposed]
    public function getTitle(): string
    {
        return (string) $this->product()->name;
    }

    /** «رجوع إلى اعتماد الوصفات» is the way back (App\Filament\Support\BackLink). */
    #[Unexposed]
    public function getBreadcrumbs(): array
    {
        return [];
    }

    #[Unexposed]
    public function getSubheading(): string|Htmlable
    {
        return RecipeReviewResource::subheading((string) $this->product()->loadMissing('brand')->brand?->name);
    }

    /** @return array<Action> */
    protected function getFormActions(): array
    {
        return [...$this->recipeActions(), $this->totals()];
    }

    /** The form holds the recipe alone: nothing of the product itself is sent to the browser. */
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
