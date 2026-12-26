<?php

namespace App\Filament\Clusters\Kitchen\Resources\Dishes\Pages;

use App\Filament\Clusters\Kitchen\Pages\KitchenRecipeAnalysis;
use App\Filament\Clusters\Kitchen\Resources\Dishes\KitchenDishResource;
use App\Filament\Support\Concerns\SavesRecipe;
use App\Filament\Support\GuardedDelete;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

/**
 * Whoever runs the kitchen approves its dishes themselves, so their edit of an approved one keeps
 * it approved with its new numbers (the owner's decision 8a, SavesRecipe).
 */
class EditKitchenDish extends EditRecord
{
    use SavesRecipe;

    protected static string $resource = KitchenDishResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('analyzeRecipe')
                ->label('تحليل الوجبة')
                ->icon('heroicon-o-calculator')
                ->color('gray')
                ->url(fn () => KitchenRecipeAnalysis::getUrl().'?product='.$this->record->id),
            GuardedDelete::one(DeleteAction::make()),
        ];
    }
}
