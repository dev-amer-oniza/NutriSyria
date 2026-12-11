<?php

namespace App\Filament\Clusters\ImportReview\Resources\IngredientRequests;

use App\Filament\Clusters\ImportReview\ImportReviewCluster;
use App\Filament\Clusters\ImportReview\Resources\IngredientRequests\Pages\ListIngredientRequests;
use App\Filament\Clusters\ImportReview\Resources\IngredientRequests\Tables\IngredientRequestsTable;
use App\Models\IngredientRequest;
use App\Services\Calculator\IngredientRequests;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * "مكوّنات مطلوبة": ingredients people looked for in the meal calculator and could not find
 * (IngredientRequests). The admin adds the food from "إضافة أغذية", then links the request to
 * its record; everyone who asked for it hears in the site bell.
 */
class IngredientRequestResource extends Resource
{
    protected static ?string $model = IngredientRequest::class;

    protected static ?string $cluster = ImportReviewCluster::class;

    protected static ?string $slug = 'requested-ingredients';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static string|BackedEnum|null $activeNavigationIcon = Heroicon::InboxArrowDown;

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'مكوّنات مطلوبة';

    protected static ?string $modelLabel = 'مكوّن مطلوب';

    protected static ?string $pluralModelLabel = 'مكوّنات مطلوبة';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['user', 'record.food']);
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = app(IngredientRequests::class)->pendingCount();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'مكوّنات تنتظر الإضافة';
    }

    public static function table(Table $table): Table
    {
        return IngredientRequestsTable::configure($table);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListIngredientRequests::route('/'),
        ];
    }
}
