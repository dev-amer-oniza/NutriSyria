<?php

namespace App\Filament\Resources\PreparationReviews\Pages;

use App\Data\Nutrition\PreparationMeal;
use App\Filament\Resources\PreparationReviews\PreparationReviewResource;
use App\Filament\Resources\RecipeReviews\RecipeReviewResource;
use App\Filament\Support\Concerns\HiddenFromAdmin;
use App\Filament\Support\Concerns\SavesPreparation;
use App\Services\Nutrition\PreparationReviews;
use App\Services\Nutrition\RecipePreview;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Components\Attributes\Unexposed;
use Livewire\Attributes\Locked;

/** What is in a preparation, for whoever approves the meals it is in: saved, those approved stay so. */
class EditPreparationReview extends EditRecord
{
    use HiddenFromAdmin;
    use SavesPreparation;

    protected static string $resource = PreparationReviewResource::class;

    /** The meal whose recipe led here, to go back to it. */
    #[Locked]
    public ?int $fromMeal = null;

    #[Unexposed]
    public function mount(int|string $record): void
    {
        parent::mount($record);

        $meal = request()->integer('meal');
        $this->fromMeal = $meal > 0 && RecipeReviewResource::getEloquentQuery()->whereKey($meal)->exists() ? $meal : null;
    }

    /**
     * Every meal with it, as saved and as typed now.
     *
     * @return list<PreparationMeal>
     */
    #[Unexposed]
    public function impact(): array
    {
        $reviews = app(PreparationReviews::class);

        return $reviews->impact($this->preparation(), $reviews->meals($this->preparation()), RecipePreview::preparation($this->data));
    }

    #[Unexposed]
    public function getTitle(): string
    {
        return "تحضير «{$this->preparation()->name}»";
    }

    #[Unexposed]
    public function getBreadcrumbs(): array
    {
        return [];
    }

    #[Unexposed]
    public function getSubheading(): string
    {
        return (string) $this->preparation()->loadMissing('brand')->brand?->name;
    }

    /** @return array{url: string, label: string} */
    #[Unexposed]
    public function backLink(): array
    {
        return $this->fromMeal
            ? ['url' => RecipeReviewResource::getUrl('edit', ['record' => $this->fromMeal]), 'label' => 'رجوع للوصفة']
            : ['url' => RecipeReviewResource::getUrl('index'), 'label' => 'رجوع إلى اعتماد الوصفات'];
    }

    #[Unexposed]
    public function areFormActionsSticky(): bool
    {
        return true;
    }

    /** @return array<Action> */
    protected function getFormActions(): array
    {
        return [
            $this->getSaveFormAction()->label('احفظ'),
            Action::make('cancel')->label('إلغاء')->link()->color('gray')->url($this->backLink()['url']),
        ];
    }

    /** Its name and the owner's private note stay on the server. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return ['weight_after_g' => $data['weight_after_g'] ?? null];
    }
}
