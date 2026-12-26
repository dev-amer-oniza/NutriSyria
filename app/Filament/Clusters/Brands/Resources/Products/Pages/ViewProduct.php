<?php

namespace App\Filament\Clusters\Brands\Resources\Products\Pages;

use App\Filament\Clusters\Brands\Pages\RecipeAnalysis;
use App\Filament\Clusters\Brands\Resources\Products\ProductResource;
use App\Filament\Support\Concerns\HiddenFromAdmin;
use App\Filament\Support\Concerns\ShowsRecipeNumbers;
use App\Filament\Support\Contracts\ShowsRecipe;
use App\Models\Product;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

/**
 * Read-only product page, for whoever may see every product and change none. Whoever may edit the
 * product is sent to its edit page, and whoever approves its recipe to the recipe's own
 * (RecipeReviewResource), once it has one.
 */
class ViewProduct extends ViewRecord implements ShowsRecipe
{
    use HiddenFromAdmin;
    use ShowsRecipeNumbers;

    protected static string $resource = ProductResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $url = $this->record instanceof Product ? ProductResource::pageUrlFor($this->record) : null;
        if ($url !== null && $url !== ProductResource::getUrl('view', ['record' => $this->record])) {
            $this->redirect($url);
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('analyzeRecipe')
                ->label('تحليل الوصفة')
                ->icon(Heroicon::OutlinedBeaker)
                ->url(fn () => RecipeAnalysis::getUrl().'?product='.$this->record->id),
        ];
    }
}
