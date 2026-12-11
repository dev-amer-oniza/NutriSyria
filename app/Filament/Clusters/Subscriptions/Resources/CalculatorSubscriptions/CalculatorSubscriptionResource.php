<?php

namespace App\Filament\Clusters\Subscriptions\Resources\CalculatorSubscriptions;

use App\Filament\Clusters\Subscriptions\Resources\CalculatorSubscriptions\Pages\ListCalculatorSubscriptions;
use App\Filament\Clusters\Subscriptions\Resources\CalculatorSubscriptions\Tables\CalculatorSubscriptionsTable;
use App\Filament\Clusters\Subscriptions\SubscriptionsCluster;
use App\Models\CalculatorSubscription;
use App\Services\Calculator\CalculatorSubscriptions;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Receipts sent for the meal calculator (CalculatorSubscriptions): the admin opens each, then
 * activates 30 days or rejects it with a reason; the person hears in the site bell.
 */
class CalculatorSubscriptionResource extends Resource
{
    protected static ?string $model = CalculatorSubscription::class;

    protected static ?string $cluster = SubscriptionsCluster::class;

    protected static ?string $slug = 'receipts';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|BackedEnum|null $activeNavigationIcon = Heroicon::ReceiptPercent;

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'الإيصالات';

    protected static ?string $modelLabel = 'إيصال';

    protected static ?string $pluralModelLabel = 'إيصالات الاشتراك';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['user', 'reviewer']);
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = app(CalculatorSubscriptions::class)->pendingCount();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'إيصالات تنتظر التفعيل';
    }

    public static function table(Table $table): Table
    {
        return CalculatorSubscriptionsTable::configure($table);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCalculatorSubscriptions::route('/'),
        ];
    }
}
