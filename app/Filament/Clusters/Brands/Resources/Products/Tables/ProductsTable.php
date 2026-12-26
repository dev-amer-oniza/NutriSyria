<?php

namespace App\Filament\Clusters\Brands\Resources\Products\Tables;

use App\Auth\BrandScope;
use App\Enums\NutritionApprovalStatus;
use App\Filament\Clusters\Brands\Resources\Brands\BrandResource;
use App\Filament\Clusters\Brands\Resources\Products\ProductResource;
use App\Filament\Support\GuardedDelete;
use App\Filament\Support\Placeholders;
use App\Models\Brand;
use App\Models\Product;
use App\Rules\SyrianPrice;
use App\Support\ArabicSearch;
use App\Support\SyrianPounds;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;

class ProductsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => NutritionApprovalStatus::withApprovalData($query)->with('brand'))
            // Filament would open the read-only page first; whoever may edit goes straight to editing.
            ->recordUrl(fn ($record) => ProductResource::pageUrlFor($record))
            ->columns([
                ImageColumn::make('img')
                    ->disk('public')
                    ->label('')
                    ->circular()
                    ->defaultImageUrl(Placeholders::image('product')),
                TextColumn::make('name')
                    ->label('الاسم')
                    ->searchable(query: ArabicSearch::column('name'))
                    ->sortable()
                    ->weight('bold')
                    ->description(self::lacksAllergens(...)),
                // Next to the name: seen on a phone with no sideways scroll.
                ...self::priceColumns(),
                TextColumn::make('category.name')
                    ->label('التصنيف')
                    ->placeholder('بلا تصنيف'),
                // Whoever has one restaurant knows whose products these are.
                TextColumn::make('brand.name')
                    ->label('البراند')
                    ->hidden(fn () => BrandResource::ownBrandId() !== null)
                    ->badge()
                    ->color('gray')
                    ->sortable(),
                TextColumn::make('nutrition_status')
                    ->label('القيم الغذائية')
                    ->state(fn ($record) => NutritionApprovalStatus::of($record))
                    ->badge(),
                IconColumn::make('is_active')
                    ->label('نشط')
                    ->boolean(),
            ])
            ->defaultSort('name')
            ->filters([
                SelectFilter::make('brand_id')
                    ->label('البراند')
                    ->relationship('brand', 'name', modifyQueryUsing: fn ($query) => BrandScope::brands($query, readOnly: true))
                    ->searchable(),
                SelectFilter::make('category_id')
                    ->label('التصنيف')
                    ->relationship('category', 'name', modifyQueryUsing: fn ($query) => $query
                        ->whereIn('brand_id', BrandScope::brands(Brand::query(), readOnly: true)->select('id'))
                        ->with('brand:id,name')->menuOrder())
                    ->getOptionLabelFromRecordUsing(fn ($record) => "{$record->name} · {$record->brand->name}"),
                Filter::make('awaiting')
                    ->label('تنتظر الاعتماد')
                    ->query(fn (Builder $query) => NutritionApprovalStatus::whereWaiting($query)),
            ])
            ->recordActions([
                // Read-only for whoever may see but not change the product (the nutritionist).
                ViewAction::make()->hidden(fn ($record) => auth()->user()?->can('update', $record)),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    GuardedDelete::many(DeleteBulkAction::make()),
                ]),
            ]);
    }

    /**
     * Said under a dish's name while nobody chose its allergens: one waiting is not approved before
     * they are, one approved before they were asked for stays on the site without them.
     */
    public static function lacksAllergens(Product $record): ?string
    {
        if ($record->allergens !== null) {
            return null;
        }

        return match (NutritionApprovalStatus::of($record)) {
            NutritionApprovalStatus::NoRecipe => null,
            NutritionApprovalStatus::Approved => 'مسبّبات الحساسية مو محدّدة',
            default => 'ناقصة: مسبّبات الحساسية',
        };
    }

    /**
     * The price, written right in the list, so a whole menu's prices are updated in one place (the
     * owner's decision 3a). The reviewer, who changes no product, only reads it.
     *
     * @return list<Column>
     */
    private static function priceColumns(): array
    {
        $writes = fn (): bool => auth()->user()?->can('create', Product::class) ?? false;

        return [
            TextInputColumn::make('price')
                ->label('السعر ('.SyrianPounds::UNIT.')')
                ->placeholder('بلا سعر')
                ->inputMode('numeric')
                // Narrower than Filament's own, so the whole box fits on a phone.
                ->extraAttributes(['style' => 'min-width: 7.5rem; max-width: 9rem'])
                ->tooltip(fn (Product $record) => $record->price ? SyrianPounds::inOld($record->price) : null)
                ->authorize('update')
                ->updateStateUsing(self::writePrice(...))
                ->visible($writes)
                ->sortable(),
            TextColumn::make('price_text')
                ->label('السعر')
                ->state(fn (Product $record) => $record->price ? SyrianPounds::text($record->price) : null)
                ->placeholder('بلا سعر')
                ->hidden($writes),
        ];
    }

    /** Checked here, not by the column's rules: those tell why only on hover, which a phone has none of. */
    private static function writePrice(Product $record, mixed $state): ?int
    {
        $check = Validator::make(['price' => $state], ['price' => ['nullable', new SyrianPrice]]);
        if ($check->fails()) {
            Notification::make()->title('ما انحفظ سعر «'.$record->name.'»')->body($check->errors()->first())->danger()->send();
        } else {
            $record->update(['price' => SyrianPounds::read($state) ?: null]);
        }

        return $record->price;
    }
}
