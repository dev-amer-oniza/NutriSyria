<?php

namespace App\Filament\Clusters\FoodDatabase\Resources\Food\Pages;

use App\Filament\Clusters\FoodDatabase\Resources\Food\FoodResource;
use App\Filament\Support\GuardedDelete;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditFood extends EditRecord
{
    protected static string $resource = FoodResource::class;

    protected function getHeaderActions(): array
    {
        return [
            GuardedDelete::one(DeleteAction::make()),
        ];
    }
}
