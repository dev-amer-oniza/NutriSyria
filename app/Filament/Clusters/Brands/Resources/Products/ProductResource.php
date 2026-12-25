<?php

namespace App\Filament\Clusters\Brands\Resources\Products;

use App\Auth\BrandScope;
use App\Filament\Clusters\Brands\BrandsCluster;
use App\Filament\Clusters\Brands\Resources\Products\Pages\CreateProduct;
use App\Filament\Clusters\Brands\Resources\Products\Pages\EditProduct;
use App\Filament\Clusters\Brands\Resources\Products\Pages\ListProducts;
use App\Filament\Clusters\Brands\Resources\Products\Pages\ViewProduct;
use App\Filament\Clusters\Brands\Resources\Products\Schemas\ProductForm;
use App\Filament\Clusters\Brands\Resources\Products\Tables\ProductsTable;
use App\Filament\Resources\RecipeReviews\RecipeReviewResource;
use App\Filament\Support\ArabicGlobalSearch;
use App\Models\Product;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ProductResource extends Resource
{
    use ArabicGlobalSearch;

    protected static ?string $model = Product::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static string|BackedEnum|null $activeNavigationIcon = Heroicon::ShoppingBag;

    protected static ?int $navigationSort = 2;

    protected static ?string $cluster = BrandsCluster::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationLabel = 'المنتجات';

    protected static ?string $modelLabel = 'منتج';

    protected static ?string $pluralModelLabel = 'المنتجات';

    /** Brand owners get their brands' products only; the nutritionist sees all (read-only). */
    public static function getEloquentQuery(): Builder
    {
        return BrandScope::products(parent::getEloquentQuery());
    }

    /**
     * The product's page for the signed-in user: edit when it is theirs to change, its recipe when
     * they approve it («اعتماد الوصفات»), else the read-only view.
     */
    public static function pageUrlFor(Product $product): string
    {
        $user = auth()->user();
        // Counted already for a list's rows (NutritionApprovalStatus::withApprovalData): asked for each, it is a query a row.
        $written = fn (): bool => (bool) ($product->getAttribute('recipe_ingredients_count') ?? $product->recipeIngredients()->exists());
        if (! $user?->can('update', $product) && $user?->can('approveNutrition', $product) && $written()) {
            return RecipeReviewResource::getUrl('edit', ['record' => $product]);
        }

        return static::getUrl($user?->can('update', $product) ? 'edit' : 'view', ['record' => $product]);
    }

    public static function getGlobalSearchResultUrl(Model $record): string
    {
        return static::pageUrlFor($record);
    }

    public static function form(Schema $schema): Schema
    {
        return ProductForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProductsTable::configure($table);
    }

    public static function getRelations(): array
    {
        // The ingredients are typed on the page itself ("٢. شو فيه؟", IngredientRows).
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProducts::route('/'),
            'create' => CreateProduct::route('/create'),
            'edit' => EditProduct::route('/{record}/edit'),
            'view' => ViewProduct::route('/{record}'),
        ];
    }
}
