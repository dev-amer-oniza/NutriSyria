<?php

namespace App\Filament\Clusters\Subscriptions;

use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * "اشتراكات الحاسبة": receipts people sent for the meal calculator, and where they pay
 * (the payment QR and account ID). The admin alone.
 */
class SubscriptionsCluster extends Cluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|BackedEnum|null $activeNavigationIcon = Heroicon::Banknotes;

    protected static ?string $navigationLabel = 'اشتراكات الحاسبة';

    protected static ?string $clusterBreadcrumb = 'اشتراكات الحاسبة';

    protected static string|UnitEnum|null $navigationGroup = 'الإعدادات';

    protected static ?int $navigationSort = 0;

    protected static ?string $slug = 'subscriptions';

    // Tabs above the page, so the receipts table keeps the full width for its dates.
    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isSuperAdmin();
    }
}
