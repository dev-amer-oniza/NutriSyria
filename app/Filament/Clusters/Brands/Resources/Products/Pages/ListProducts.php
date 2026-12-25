<?php

namespace App\Filament\Clusters\Brands\Resources\Products\Pages;

use App\Filament\Clusters\Brands\Resources\Products\ProductResource;
use App\Filament\Resources\RecipeReviews\RecipeReviewResource;
use App\Filament\Support\Concerns\HiddenFromAdmin;
use App\Models\User;
use App\Policies\ProductPolicy;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProducts extends ListRecords
{
    use HiddenFromAdmin;

    protected static string $resource = ProductResource::class;

    /** A client's nutritionist approves recipes and browses no menu: their list is «اعتماد الوصفات». */
    public function mount(): void
    {
        parent::mount();

        $user = auth()->user();
        if ($user instanceof User && ! (new ProductPolicy)->browsesMenus($user)) {
            $this->redirect(RecipeReviewResource::getUrl('index'));
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
