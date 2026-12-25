<?php

namespace App\Filament\Widgets;

use App\Auth\BrandScope;
use App\Enums\NutritionApprovalStatus;
use App\Filament\Clusters\Brands\Resources\Brands\BrandResource;
use App\Filament\Clusters\Brands\Resources\Products\ProductResource;
use App\Models\Product;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/**
 * Products whose official nutrition values wait for whoever approves them: none approved yet, or
 * the recipe changed after the approval. For the brand owner, to see what is still waiting;
 * whoever approves works in «اعتماد الوصفات» instead (RecipeReviewResource).
 */
class ProductsAwaitingApproval extends TableWidget
{
    protected static ?int $sort = 4;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->can('viewAny', Product::class) && ! $user->approvesRecipes();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('منتجات تنتظر اعتماد القيم الغذائية')
            ->query(fn () => self::query())
            ->columns([
                TextColumn::make('name')->label('المنتج')->weight('bold'),
                // Whoever has one restaurant knows whose products these are.
                TextColumn::make('brand.name')->label('البراند')->badge()->color('gray')->hidden(fn () => BrandResource::ownBrandId() !== null),
                TextColumn::make('status')
                    ->label('الحالة')
                    ->state(fn (Product $record) => NutritionApprovalStatus::of($record))
                    ->badge(),
                TextColumn::make('recipe_ingredients_count')->label('المكوّنات')->badge()->color('gray'),
                TextColumn::make('updated_at')->label('آخر تعديل')->since(),
            ])
            ->recordUrl(fn (Product $record) => ProductResource::pageUrlFor($record))
            ->emptyStateHeading('لا شيء ينتظر')
            ->emptyStateDescription('كل المنتجات التي لها وصفة معتمدة قيمها، ولم تتغير بعد الاعتماد.')
            ->defaultSort('updated_at', 'desc')
            ->paginated([5, 10, 25])
            ->defaultPaginationPageOption(5);
    }

    /** Has a recipe, and either no official values or a recipe changed after their approval. */
    private static function query(): Builder
    {
        return NutritionApprovalStatus::whereNotOfficial(
            BrandScope::products(NutritionApprovalStatus::withApprovalData(Product::query()->with('brand'))),
        );
    }
}
