<?php

namespace App\Filament\Clusters\Brands;

use App\Auth\Access;
use App\Enums\BrandKind;
use App\Filament\Clusters\Brands\Resources\Brands\BrandResource;
use App\Models\Brand;
use App\Policies\ProductPolicy;
use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class BrandsCluster extends Cluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|BackedEnum|null $activeNavigationIcon = Heroicon::BuildingStorefront;

    protected static ?string $navigationLabel = 'البراندات والمنتجات';

    protected static ?string $clusterBreadcrumb = 'البراندات والمنتجات';

    protected static string|UnitEnum|null $navigationGroup = 'المطاعم والبراندات';

    protected static ?int $navigationSort = 1;

    /**
     * Not for whoever only approves recipes, a reviewer or a client's nutritionist: that is
     * «اعتماد الوصفات» (RecipeReviewResource), the one list of them (ProductPolicy::browsesMenus).
     */
    public static function shouldRegisterNavigation(): bool
    {
        $user = auth()->user();

        return parent::shouldRegisterNavigation()
            && ($user === null || $user->isSuperAdmin() || (new ProductPolicy)->browsesMenus($user) || $user->can('viewAny', Brand::class));
    }

    /**
     * Named after what each role finds in it: a brand owner their restaurant and its products,
     * the admin the clients only (restaurants and brands; products are not theirs), the nutritionist the products to review.
     */
    public static function getNavigationLabel(): string
    {
        $user = auth()->user();

        return match (true) {
            self::forOwner() => match (BrandResource::ownerKind()) {
                BrandKind::Brand => 'براندي ومنتجاتي',
                BrandKind::Restaurant => 'مطعمي ومنتجاتي',
                null => 'مطاعمي ومنتجاتي',
            },
            (bool) $user?->isSuperAdmin() => 'العملاء',
            $user !== null && ! $user->allows(Access::BRANDS_MANAGE_ALL) && ! $user->allows(Access::BRANDS_MANAGE_OWN) => 'منتجات المطاعم',
            default => static::$navigationLabel,
        };
    }

    public static function getClusterBreadcrumb(): ?string
    {
        return static::getNavigationLabel();
    }

    private static function forOwner(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->allows(Access::BRANDS_MANAGE_OWN) && ! $user->allows(Access::BRANDS_MANAGE_ALL);
    }
}
