<?php

namespace App\Filament\Clusters\ImportReview\Resources\IngredientRequests\Pages;

use App\Filament\Clusters\ImportReview\Pages\AddFoods;
use App\Filament\Clusters\ImportReview\Resources\IngredientRequests\IngredientRequestResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListIngredientRequests extends ListRecords
{
    protected static string $resource = IngredientRequestResource::class;

    public function getSubheading(): ?string
    {
        return 'مكوّنات دوّر عليها الناس بحاسبة الوجبات وما لقوها. أضف الغذاء من «إضافة أغذية» (بحث USDA أو من مصدر آخر)، ثم اربط الطلب به: يوصل إشعار لكل من طلبه. الطلبات لنفس المكوّن تُجاب معاً.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('add')
                ->label('إضافة أغذية')
                ->icon(Heroicon::OutlinedPlus)
                ->url(AddFoods::getUrl())
                ->visible(AddFoods::canAccess()),
        ];
    }
}
