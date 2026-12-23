<?php

namespace App\Filament\Clusters\FoodDatabase\Resources\Food\Pages;

use App\Filament\Clusters\FoodDatabase\Resources\Food\FoodResource;
use App\Models\Food;
use App\Support\Spreadsheet\XlsxWriter;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListFood extends ListRecords
{
    protected static string $resource = FoodResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->exportAction(),
            CreateAction::make(),
        ];
    }

    /** Everything we hold on every food, to review in Excel (FoodExport). */
    private function exportAction(): Action
    {
        $available = XlsxWriter::isAvailable();

        return Action::make('export')
            ->label('تصدير الأغذية')
            ->icon('heroicon-o-arrow-down-tray')
            ->color('gray')
            ->visible(fn (): bool => (bool) auth()->user()?->can('export', Food::class))
            ->disabled(! $available)
            ->tooltip($available
                ? 'ملف إكسل بكل الأغذية: مصدرها وشكلها وحصصها وعناصرها الغذائية. للمراجعة، والتعديل يكون من هنا.'
                : 'فعّل إضافة zip في PHP على السيرفر ليعمل التصدير.')
            ->url($available ? route('foods.export') : null);
    }
}
