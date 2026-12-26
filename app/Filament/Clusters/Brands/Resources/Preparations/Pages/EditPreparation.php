<?php

namespace App\Filament\Clusters\Brands\Resources\Preparations\Pages;

use App\Filament\Clusters\Brands\Resources\Preparations\Pages\Concerns\ReturnsToProduct;
use App\Filament\Clusters\Brands\Resources\Preparations\PreparationResource;
use App\Filament\Support\Concerns\HiddenFromAdmin;
use App\Filament\Support\Concerns\SavesPreparation;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPreparation extends EditRecord
{
    use HiddenFromAdmin;
    use ReturnsToProduct;
    use SavesPreparation;

    protected static string $resource = PreparationResource::class;

    protected function getHeaderActions(): array
    {
        return [PreparationResource::deleteAction(DeleteAction::make())];
    }
}
