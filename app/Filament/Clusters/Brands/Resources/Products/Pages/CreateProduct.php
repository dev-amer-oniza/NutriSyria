<?php

namespace App\Filament\Clusters\Brands\Resources\Products\Pages;

use App\Filament\Clusters\Brands\Resources\Products\ProductResource;
use App\Filament\Support\Concerns\HiddenFromAdmin;
use App\Filament\Support\Concerns\ShowsRecipeNumbers;
use App\Filament\Support\Contracts\ShowsRecipe;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;

class CreateProduct extends CreateRecord implements ShowsRecipe
{
    use HiddenFromAdmin;
    use ShowsRecipeNumbers;

    protected static string $resource = ProductResource::class;

    protected static bool $canCreateAnother = false;

    /** @return array<Action> */
    protected function getFormActions(): array
    {
        return [$this->getCreateFormAction()->label('احفظ'), $this->totals()];
    }
}
