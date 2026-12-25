<?php

namespace App\Filament\Resources\RecipeReviews\Tables;

use App\Auth\Access;
use App\Enums\NutritionApprovalStatus;
use App\Filament\Resources\RecipeReviews\Pages\ListRecipeReviews;
use App\Filament\Resources\RecipeReviews\RecipeReviewResource;
use App\Models\Brand;
use App\Models\Nutrient;
use App\Models\Preparation;
use App\Models\Product;
use App\Models\User;
use App\Services\Brands\BrandNutritionist;
use App\Services\Nutrition\RecipeDiff;
use App\Services\Nutrition\RecipeReviews;
use App\Support\ArabicSearch;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ColumnGroup;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The owner's table (decisions 11a 12a): one row a meal with the numbers of what is sold (كيس
 * 100 غ), «اعتمد» and «التفاصيل» at its end, and the whole recipe behind it. No filter to begin with: what waits
 * comes first. On a phone each row is a card (theme.css, .ns-reviews).
 */
final class RecipeReviewsTable
{
    /** Always there; the units under the names, as short as they are said. */
    private const MACROS = ['energy_kcal' => ['سعرات', 'سعرة'], 'protein_g' => ['بروتين', 'غ'], 'carbohydrate_g' => ['كارب', 'غ'], 'fat_g' => ['دهون', 'غ']];

    /** Shown unless hidden from «الأعمدة»; every other nutrient is there to be added. */
    private const DETAILS = ['fiber_g' => ['ألياف', 'غ'], 'fat_sat_g' => ['مشبعة', 'غ'], 'sugars_g' => ['سكريات', 'غ'],
        'sodium_mg' => ['صوديوم', 'ملغ'], 'iron_mg' => ['حديد', 'ملغ'], 'calcium_mg' => ['كالسيوم', 'ملغ']];

    private const UNITS = ['g' => 'غ', 'mg' => 'ملغ', 'ug' => 'مكغ', 'kJ' => 'كيلوجول', 'kcal' => 'سعرة'];

    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query, ListRecipeReviews $livewire) => self::waitingFirst($query->with('brand')
                ->when($livewire->preparation(), fn (Builder $query, Preparation $preparation) => $query
                    ->whereHas('recipeIngredients', fn (Builder $line) => $line->where('preparation_id', $preparation->id)))))
            ->header(fn (ListRecipeReviews $livewire) => ($preparation = $livewire->preparation()) === null ? null
                : view('filament.resources.recipe-reviews.preparation-strip', $livewire->preparationStrip($preparation)))
            ->recordUrl(fn (Product $record) => RecipeReviewResource::getUrl('edit', ['record' => $record]))
            ->searchPlaceholder('دوّر على وجبة أو مكوّن')
            ->columns([
                ViewColumn::make('name')
                    ->label('الوجبة وحجم البيع')
                    ->view('filament.resources.recipe-reviews.meal')
                    ->viewData(fn (Product $record, ListRecipeReviews $livewire) => ['review' => $livewire->reviewOf($record), 'client' => self::clientOf($record)])
                    ->searchable(query: self::search(...)),
                ColumnGroup::make('المغذيات الكبرى', self::columns(self::MACROS))->alignment(Alignment::Center),
                ColumnGroup::make('المغذيات الصغرى والتفاصيل', [
                    ...self::columns(self::DETAILS, toggleable: true),
                    ...self::columns(self::others(), toggleable: true, hidden: true),
                ])->alignment(Alignment::Center),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('الحالة')
                    ->placeholder('كل الحالات')
                    ->options(['waiting' => 'غير معتمدة', 'approved' => 'معتمدة'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'waiting' => $query->where(fn (Builder $q) => $q
                            ->whereHas('reviewNotes', fn (Builder $note) => $note->whereNull('resolved_at'))
                            ->orWhere(fn (Builder $q) => NutritionApprovalStatus::whereNotOfficial($q))),
                        'approved' => $query
                            ->whereDoesntHave('reviewNotes', fn (Builder $note) => $note->whereNull('resolved_at'))
                            ->whereNot(fn (Builder $q) => NutritionApprovalStatus::whereNotOfficial($q)),
                        default => $query,
                    }),
                SelectFilter::make('brand_id')
                    ->label('المطعم')
                    ->placeholder('كل المطاعم')
                    ->options(self::brands(...))
                    ->visible(fn () => count(self::brands()) > 1),
            ])
            // In sight, two short lists beside the search: nothing to open to know they are there.
            ->filtersLayout(FiltersLayout::AboveContent)
            ->filtersFormColumns(['default' => 2])
            ->deferFilters(false)
            ->columnManagerTriggerAction(fn (Action $action) => $action->button()->label('الأعمدة'))
            ->recordActions([
                self::action('approve', 'اعتمد', fn (Product $record, ListRecipeReviews $livewire) => $livewire->reviewOf($record)->approvable())
                    ->button()
                    ->action(fn (Product $record, ListRecipeReviews $livewire) => $livewire->approve([$record])),
                self::link('open', 'افتح الوصفة', fn (Product $record, ListRecipeReviews $livewire) => $livewire->reviewOf($record)->status->needsReview()
                    && ! $livewire->reviewOf($record)->approvable())
                    ->button()->outlined()->color('warning'),
                self::link('approved', 'معتمدة', fn (Product $record, ListRecipeReviews $livewire) => $livewire->reviewOf($record)->status === NutritionApprovalStatus::Approved)
                    ->badge()->color('success')->icon(Heroicon::OutlinedCheckCircle),
                self::link('withRestaurant', 'عند المطعم', fn (Product $record, ListRecipeReviews $livewire) => $livewire->reviewOf($record)->status === NutritionApprovalStatus::ChangesRequested)
                    ->badge()->color('gray'),
                // What is in it, without leaving the table: the row itself keeps to the numbers.
                Action::make('details')
                    ->label('التفاصيل')
                    ->button()->color('gray')
                    ->modalHeading(fn (Product $record) => $record->name)
                    ->modalDescription(fn (Product $record, ListRecipeReviews $livewire) => implode(' · ', array_filter([$livewire->reviewOf($record)->size(), self::clientOf($record)])))
                    ->modalContent(fn (Product $record, ListRecipeReviews $livewire) => view('filament.resources.recipe-reviews.details', [
                        'review' => $livewire->reviewOf($record),
                        'recipe' => app(RecipeReviews::class)->contents($record, $livewire->reviewOf($record)),
                    ]))
                    ->modalWidth(Width::Large)
                    // A long recipe opens at its top, its two buttons in reach.
                    ->stickyModalHeader()->stickyModalFooter()
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('إغلاق')
                    ->extraModalFooterActions(fn (Product $record) => [
                        Action::make('fullRecipe')->label('افتح الوصفة')->color('primary')
                            ->url(RecipeReviewResource::getUrl('edit', ['record' => $record])),
                    ]),
            ])
            ->toolbarActions([
                BulkAction::make('approveSelected')
                    ->label('اعتمد المحدّد')
                    ->icon(Heroicon::OutlinedCheckBadge)
                    ->color('primary')
                    ->action(function (Collection $records, ListRecipeReviews $livewire): void {
                        /** @var Collection<int, Product> $records */
                        $livewire->approve($records);
                    })
                    ->deselectRecordsAfterCompletion(),
            ])
            ->selectCurrentPageOnly()
            ->checkIfRecordIsSelectableUsing(fn (Product $record, ListRecipeReviews $livewire) => $livewire->reviewOf($record)->approvable())
            ->extraAttributes(['class' => 'ns-reviews'])
            ->paginated([25, 50])
            ->defaultPaginationPageOption(25)
            ->emptyStateIcon(Heroicon::OutlinedClipboardDocumentCheck)
            ->emptyStateHeading('ما في وصفات بعد')
            ->emptyStateDescription('لما يكتب المطعم وصفة وجبة، بتطلع هون بأرقامها.');
    }

    /**
     * @param  array<string, array{string, string}>  $nutrients  code => [name, unit]
     * @return list<TextColumn>
     */
    private static function columns(array $nutrients, bool $toggleable = false, bool $hidden = false): array
    {
        $columns = [];
        foreach ($nutrients as $code => [$name, $unit]) {
            $columns[] = TextColumn::make("nutrient_{$code}")
                ->label($name)
                ->state(fn (Product $record, ListRecipeReviews $livewire) => self::value($code, $livewire->reviewOf($record)->values[$code] ?? null, isset($livewire->reviewOf($record)->partial[$code])))
                // On a card, where there is no heading over it.
                ->extraCellAttributes(['data-label' => "{$name} ({$unit})", 'class' => 'ns-reviews-value '.($code === 'energy_kcal' ? 'ns-reviews-kcal' : '')])
                ->extraAttributes(['dir' => 'ltr'])
                ->extraHeaderAttributes(['data-unit' => $unit, 'class' => 'ns-reviews-head'])
                ->tooltip(fn (Product $record, ListRecipeReviews $livewire) => ($foods = $livewire->reviewOf($record)->partial[$code] ?? []) === []
                    ? null : 'على الأقل: قيمة '.implode('، ', $foods).' مو معروفة بمصدرنا')
                ->description(fn (Product $record, ListRecipeReviews $livewire) => $code === 'energy_kcal'
                    && $livewire->reviewOf($record)->status === NutritionApprovalStatus::Changed && ($was = $livewire->reviewOf($record)->wasKcal) !== null
                        ? 'كانت '.number_format($was) : null)
                ->weight($code === 'energy_kcal' ? FontWeight::Bold : null)
                ->alignment(Alignment::Center)
                ->toggleable($toggleable, isToggledHiddenByDefault: $hidden);
        }

        return $columns;
    }

    /** "343", "8.8", "61+" when a food's amount of it is not known, "—" when nothing is. */
    private static function value(string $code, ?float $amount, bool $partial): string
    {
        if ($amount === null) {
            return '—';
        }
        $text = match (true) {
            str_starts_with($code, 'energy_') => number_format($amount),
            str_ends_with($code, '_g') => number_format($amount, 1),
            // Salts and vitamins run from thousands to hundredths.
            default => RecipeDiff::number(round($amount, $amount >= 10 ? 0 : ($amount >= 1 ? 1 : 2))),
        };

        return $text.($partial ? '+' : '');
    }

    /** @return array<string, array{string, string}> the nutrients not named above, in the platform's order */
    private static function others(): array
    {
        return Nutrient::query()->where('is_active', true)->whereNotIn('code', [...array_keys(self::MACROS), ...array_keys(self::DETAILS)])
            ->orderBy('display_order')->get(['code', 'name_ar', 'unit'])
            ->mapWithKeys(fn (Nutrient $n) => [$n->code => [(string) $n->name_ar, self::UNITS[$n->unit] ?? (string) $n->unit]])->all();
    }

    private static function action(string $name, string $label, \Closure $visible): Action
    {
        return Action::make($name)->label($label)->visible($visible);
    }

    private static function link(string $name, string $label, \Closure $visible): Action
    {
        return self::action($name, $label, $visible)->url(fn (Product $record) => RecipeReviewResource::getUrl('edit', ['record' => $record]));
    }

    /** @return array<int, string> the clients with a recipe in this person's table */
    private static function brands(): array
    {
        $memo = request()->attributes;
        if (! $memo->has('recipe_review_brands')) {
            $memo->set('recipe_review_brands', Brand::query()
                ->whereIn('id', RecipeReviewResource::getEloquentQuery()->toBase()->select('products.brand_id'))
                ->orderBy('name')->pluck('name', 'id')->all());
        }

        return $memo->get('recipe_review_brands');
    }

    /** Whose meal it is, for a person with more than one client: with one, it would repeat on every row. */
    private static function clientOf(Product $product): ?string
    {
        return count(self::brands()) > 1 ? $product->brand?->name : null;
    }

    /** By the meal, or anything in it: a food, or a preparation by its name. */
    private static function search(Builder $query, string $search): Builder
    {
        return $query->where(fn (Builder $q) => ArabicSearch::constrain($q, ['products.name'], $search)
            ->orWhereHas('recipeIngredients', fn (Builder $line) => $line->where(fn (Builder $line) => $line
                ->whereHas('ingredientRecord.food', fn (Builder $food) => ArabicSearch::constrain($food, ['name_ar'], $search))
                ->orWhereHas('preparation', fn (Builder $prep) => ArabicSearch::constrain($prep, ['name'], $search)))));
    }

    /**
     * What waits for this person, then what waits for a client's own nutritionist (the reviewers
     * are its backup), then a recipe not finished, one its restaurant has to change, and what is
     * approved. The newest change first in each.
     */
    private static function waitingFirst(Builder $query): Builder
    {
        $user = auth()->user();
        $others = $user instanceof User && $user->allows(Access::NUTRITION_APPROVE)
            ? array_values(array_diff(BrandNutritionist::linkedBrandIds(), $user->reviewedBrandIds())) : [];

        $noted = DB::table('product_review_notes')->selectRaw('1')->whereColumn('product_id', 'products.id')->whereNull('resolved_at');
        $waits = NutritionApprovalStatus::whereNotOfficial(Product::query())->toBase()->select('products.id');
        $unweighed = DB::table('product_recipes')->selectRaw('1')->whereColumn('product_id', 'products.id')->whereNull('weight_after_cooking_g');
        $theirs = $others === [] ? '1 = 0' : 'products.brand_id in ('.implode(',', $others).')';

        return $query->orderByRaw(
            "case when exists ({$noted->toSql()}) then 3 when products.id not in ({$waits->toSql()}) then 4 when exists ({$unweighed->toSql()}) then 2 when {$theirs} then 1 else 0 end",
            [...$noted->getBindings(), ...$waits->getBindings(), ...$unweighed->getBindings()],
        )->orderByDesc('ingredients_changed_at')->orderByDesc('products.id');
    }
}
