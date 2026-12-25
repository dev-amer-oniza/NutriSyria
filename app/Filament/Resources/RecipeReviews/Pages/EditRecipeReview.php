<?php

namespace App\Filament\Resources\RecipeReviews\Pages;

use App\Data\Nutrition\RecipeReview;
use App\Enums\NutritionApprovalStatus;
use App\Filament\Clusters\Brands\Pages\RecipeAnalysis;
use App\Filament\Resources\RecipeReviews\RecipeReviewResource;
use App\Filament\Support\Concerns\HiddenFromAdmin;
use App\Filament\Support\Concerns\SavesRecipe;
use App\Services\Nutrition\RecipePreview;
use App\Services\Nutrition\RecipeReviews;
use App\Services\Nutrition\RecipeSnapshots;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/** One recipe as whoever approves it reads it, and edits it when they see fit (the owner's decision 6a). */
class EditRecipeReview extends EditRecord
{
    use HiddenFromAdmin;
    use SavesRecipe;

    protected static string $resource = RecipeReviewResource::class;

    private ?RecipeReview $review = null;

    /** @var array<string, mixed>|null */
    private ?array $preview = null;

    /** @var array<int|string, array<string, mixed>>|null */
    private ?array $preparations = null;

    /** The saved recipe: where it stands, and what it was approved with. Once per drawing of the page. */
    #[Unexposed]
    public function review(): RecipeReview
    {
        return $this->review ??= app(RecipeReviews::class)->one($this->product());
    }

    /**
     * What is typed now, saved or not (RecipePreview::of).
     *
     * @return array<string, mixed>
     */
    #[Unexposed]
    public function preview(): array
    {
        return $this->preview ??= app(RecipePreview::class)->of($this->data['recipe'] ?? null);
    }

    /**
     * The restaurant's preparations in the saved recipe, with what is in each.
     *
     * @return array<int|string, array<string, mixed>> by id
     */
    #[Unexposed]
    public function preparations(): array
    {
        return $this->preparations ??= app(RecipeSnapshots::class)->one($this->product())['preparations'] ?? [];
    }

    #[Unexposed]
    public function rendering(): void
    {
        $this->review = $this->preview = $this->preparations = null;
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

    /** Every save button in reach, however long the recipe. */
    #[Unexposed]
    public function areFormActionsSticky(): bool
    {
        return true;
    }

    protected function getHeaderActions(): array
    {
        return [
            // Where each number comes from, food by food.
            Action::make('analyzeRecipe')
                ->label('من وين الأرقام؟')
                ->icon(Heroicon::OutlinedCalculator)
                ->color('gray')
                ->url(fn () => RecipeAnalysis::getUrl().'?product='.$this->product()->id),
        ];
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
