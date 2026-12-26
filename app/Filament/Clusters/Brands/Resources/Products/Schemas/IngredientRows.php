<?php

namespace App\Filament\Clusters\Brands\Resources\Products\Schemas;

use App\Auth\Access;
use App\Data\Nutrition\Made;
use App\Enums\FoodSourceStatus;
use App\Filament\Clusters\Brands\Resources\Categories\ProductCategoryResource;
use App\Models\FoodSourceRecord;
use App\Models\MeasureUnit;
use App\Models\Preparation;
use App\Models\PreparationIngredient;
use App\Models\Product;
use App\Services\Import\ArabicNormalizer;
use App\Services\Nutrition\GramsConversion;
use App\Services\Nutrition\GramsConverter;
use App\Services\Nutrition\MadeGraph;
use App\Services\Nutrition\RecipeAnalysisService;
use App\Services\Nutrition\RecipeDiff;
use App\Support\ArabicSearch;
use App\Support\SourceNote;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/**
 * "② شو فيه؟": the recipe's ingredients typed on the product page itself, one row each, with
 * the grams shown as soon as a row is complete (the owner's request: no separate table to find
 * after saving, no window per ingredient). Shared by restaurant products and kitchen dishes.
 *
 * The rules are the ones the old ingredients table applied: approved records only (checked on
 * the server), a size asked only when the food has several for that unit (PortionResolver).
 */
class IngredientRows
{
    /** The four values a record needs to be usable on its own (the owner's decision 2a). */
    private const CORE = ['energy_kcal' => 'السعرات', 'protein_g' => 'البروتين', 'fat_g' => 'الدهون', 'carbohydrate_g' => 'الكربوهيدرات'];

    /** Where a row of a product's recipe keeps what the brand made itself, by its kind. */
    private const PRODUCT_COLUMNS = [Made::PREPARATION => 'preparation_id', Made::PRODUCT => 'ingredient_product_id'];

    /** And a row of a preparation. */
    private const PREPARATION_COLUMNS = [Made::PRODUCT => 'product_id'];

    /** @param  bool  $own  what the restaurant makes itself is offered beside the foods; a kitchen dish has none */
    public static function repeater(bool $own = true): Repeater
    {
        return Repeater::make('ingredients')
            ->hiddenLabel()
            ->relationship('ingredients')
            ->orderColumn('sort_order')
            // One line per ingredient, like a shopping list: easy to scan, no card per row.
            ->table([...self::columns(food: 34, amount: 11, unit: 16, size: 17, weight: 12),
                TableColumn::make('على الوجه')->width('10%')->verticalAlignment('ns-cell-top')])
            ->schema(self::fields($own))
            // A new dish opens on its first row. A row left completely empty is not saved, so a
            // dish can be kept before its recipe is written; a started row asks for the rest.
            ->defaultItems(1)
            ->mutateRelationshipDataBeforeCreateUsing(fn (array $data): ?array => self::isBlank($data) ? null : self::toColumns($data, self::PRODUCT_COLUMNS))
            ->mutateRelationshipDataBeforeSaveUsing(fn (array $data): array => self::toColumns($data, self::PRODUCT_COLUMNS))
            ->mutateRelationshipDataBeforeFillUsing(fn (array $data): array => self::toField($data, self::PRODUCT_COLUMNS))
            ->addActionLabel('أضف مكوّناً')
            // Narrow screens (a phone): a compact two-column card per row (theme.css).
            ->extraAttributes(['class' => 'ns-recipe-rows'])
            ->reorderable()
            ->live();
    }

    /**
     * What a preparation is made of (تحضيراتي): the same rows, without "على الوجه", and of foods
     * only (the owner's request). One of the brand's products saved in it before stays, and counts.
     */
    public static function preparationRepeater(): Repeater
    {
        return Repeater::make('ingredients')
            ->hiddenLabel()
            ->relationship('ingredients')
            ->orderColumn('sort_order')
            ->table(self::columns(food: 40, amount: 14, unit: 18, size: 16, weight: 12))
            ->schema(array_slice(self::fields(own: false), 0, 5))
            ->defaultItems(1)
            ->minItems(1)
            ->mutateRelationshipDataBeforeCreateUsing(fn (array $data): ?array => self::isBlank($data) ? null : self::toColumns($data, self::PREPARATION_COLUMNS))
            ->mutateRelationshipDataBeforeSaveUsing(fn (array $data): array => self::toColumns($data, self::PREPARATION_COLUMNS))
            ->mutateRelationshipDataBeforeFillUsing(fn (array $data): array => self::toField($data, self::PREPARATION_COLUMNS))
            ->addActionLabel('أضف مكوّناً')
            ->extraAttributes(['class' => 'ns-recipe-rows'])
            ->reorderable()
            ->live();
    }

    /**
     * The five columns both kinds of rows share, their widths in percent. Each cell carries its
     * own class (Filament writes an alignment it does not know as a class on the cell), and
     * theme.css places it by that name, never by its position: a row alone has no drag handle, a
     * read-only one no bin, and counting cells then put the ingredient in the handle's 20 pixels
     * (the owner's report).
     *
     * @return list<TableColumn>
     */
    private static function columns(int $food, int $amount, int $unit, int $size, int $weight): array
    {
        return [
            TableColumn::make('المكوّن')->markAsRequired()->width("{$food}%")->verticalAlignment('ns-cell-food'),
            TableColumn::make('الكمية')->markAsRequired()->width("{$amount}%")->verticalAlignment('ns-cell-amount'),
            TableColumn::make('الوحدة')->markAsRequired()->width("{$unit}%")->verticalAlignment('ns-cell-unit'),
            TableColumn::make('أي حجم؟')->width("{$size}%")->verticalAlignment('ns-cell-size'),
            TableColumn::make('الوزن')->width("{$weight}%")->verticalAlignment('ns-cell-weight'),
        ];
    }

    /**
     * The row as typed → the columns it is saved in.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $columns
     * @return array<string, mixed>
     */
    private static function toColumns(array $data, array $columns): array
    {
        $value = $data['food_source_record_id'] ?? null;
        $made = self::isMade($value);

        return [...$data,
            ...array_combine($columns, array_map(fn (string $kind) => Made::id($kind, $value), array_keys($columns))),
            'food_source_record_id' => $made ? null : $value,
            'food_portion_id' => $made ? null : ($data['food_portion_id'] ?? null),
        ];
    }

    /**
     * And back: what the brand made shows in the same field as a food, by its key: "p12" (كريمة تمر
     * · تحضيري), "m7" (كرانولا · منتجي).
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $columns
     * @return array<string, mixed>
     */
    private static function toField(array $data, array $columns): array
    {
        foreach ($columns as $kind => $column) {
            if ($data[$column] ?? null) {
                $data['food_source_record_id'] = Made::key($kind, (int) $data[$column]);
            }
        }

        return $data;
    }

    /** Something the brand made itself is on the row, of either kind: weighed in grams, with no sizes. */
    private static function isMade(mixed $value): bool
    {
        return Made::id(Made::PREPARATION, $value) !== null || Made::id(Made::PRODUCT, $value) !== null;
    }

    /**
     * @param  bool  $own  what the brand makes itself may be picked beside the foods
     * @return list<Component|Field>
     */
    private static function fields(bool $own): array
    {
        return [
            Select::make('food_source_record_id')
                ->label('المكوّن')
                ->placeholder('اكتب اسمه: عدس، بصل، زيت زيتون…')
                // Approved records only: pending or rejected data never reaches a recipe. What the
                // brand made itself first (كريمة تمر · تحضيري، كرانولا · منتجي).
                // The same list for every row: built once per request, not once per row.
                ->options(fn ($livewire) => ($own ? array_map(e(...), self::ownOptions($livewire)) : [])
                    + self::memo('ingredient_options', fn () => self::options(withNotes: true)))
                ->getSearchResultsUsing(fn (string $search, $livewire) => ($own ? array_map(e(...), self::ownOptions($livewire, $search)) : [])
                    + self::options($search, withNotes: true))
                ->getOptionLabelUsing(fn ($value, $livewire) => self::isMade($value)
                    ? (($name = ($own ? self::ownOptions($livewire) : self::savedIn($livewire))[$value] ?? self::ownLabel((string) $value)) === null ? null : e($name))
                    : (self::memo('ingredient_options', fn () => self::options(withNotes: true))[(int) $value]
                    ?? self::memo("ingredient_label.{$value}", function () use ($value) {
                        $r = FoodSourceRecord::with(['food', 'foodForm', 'dataSource'])->find($value);

                        return $r ? self::withNote(self::labelFor($r), $r) : null;
                    })))
                // For the note's own line under the name (withNote). Written into the page as it
                // is, so every name in these lists goes through e(): a restaurant types some.
                ->allowHtml()
                ->searchable()
                // Always open below the field: flipping above it on a phone moved the search box,
                // and the page jumped when the keyboard came up (the owner's report).
                ->position('bottom')
                ->live()
                ->afterStateUpdated(fn (Get $get, Set $set) => self::presetPortion($get, $set))
                // A searchable select accepts any id the browser sends: check it on the server.
                ->rules(fn ($livewire) => [function (string $attribute, mixed $value, \Closure $fail) use ($livewire, $own): void {
                    $ok = self::isMade($value)
                        ? array_key_exists((string) $value, $own ? self::ownOptions($livewire) : self::savedIn($livewire))
                        : FoodSourceRecord::query()->whereKey((int) $value)->where('status', FoodSourceStatus::Active)->exists();
                    if (! $ok) {
                        $fail('اختار مكوّناً من القائمة.');
                    }
                }])
                ->required(fn (Get $get) => self::started($get))
                ->columnSpan(['default' => 12, 'md' => 5]),

            TextInput::make('amount')
                ->label('الكمية')
                // The table hides each field's label (its column names it); this keeps it for screen readers.
                ->extraInputAttributes(['aria-label' => 'الكمية'])
                ->numeric()
                ->minValue(0)
                // The number keypad with a decimal point on phones (½ كوب = 0.5).
                ->inputMode('decimal')
                ->live(onBlur: true)
                ->required(fn (Get $get) => self::started($get))
                ->columnSpan(['default' => 6, 'md' => 2]),

            Select::make('measure_unit_id')
                ->label('الوحدة')
                // The units, loaded once for all rows (a relationship select reloaded them per row).
                ->options(fn () => self::units())
                // A short list (about twenty): searched in the browser, with no trip to the server
                // per letter typed (the owner's report: the field was slow).
                ->getOptionLabelUsing(fn ($value) => self::units()[(int) $value] ?? null)
                ->rules([Rule::exists('measure_units', 'id')])
                ->required(fn (Get $get) => self::started($get))
                ->searchable()
                ->live()
                ->afterStateUpdated(fn (Get $get, Set $set) => self::presetPortion($get, $set))
                ->native(false)
                ->columnSpan(['default' => 6, 'md' => 2]),

            // Shown only when the food has several sizes of this unit (small / medium / large).
            Select::make('food_portion_id')
                ->label('أي حجم؟')
                ->placeholder('اختار الحجم')
                ->options(fn (Get $get) => collect(self::choicesFor($get))->pluck('label', 'id')->all())
                ->visible(fn (Get $get) => self::choicesFor($get) !== [])
                // Required only when the food has no default size that settles it.
                ->required(fn (Get $get) => self::autoConversion($get)?->status === GramsConversion::AMBIGUOUS_PORTION)
                ->rules(fn (Get $get) => [Rule::in(array_column(self::choicesFor($get), 'id'))])
                ->live()
                ->native(false)
                ->columnSpan(['default' => 12, 'md' => 5]),

            // The answer, right on the row: "= 400 غ" or why it cannot be weighed.
            TextEntry::make('grams_preview')
                ->label('الوزن')
                ->state(fn (Get $get, $livewire) => self::gramsText($get, $livewire))
                ->color(fn (Get $get, $livewire) => str_starts_with(self::gramsText($get, $livewire), '=') ? 'success' : 'warning')
                // The engine's full reason, for whoever wants it; the row keeps a short line.
                ->tooltip(fn (Get $get, $livewire) => ($c = self::conversion($get, $livewire)) && ! $c->ok() ? $c->message : null)
                ->weight('bold')
                ->columnSpan(['default' => 12, 'md' => 3]),

            Toggle::make('is_added_after_cooking')
                ->label('على الوجه')
                ->extraAttributes(['aria-label' => 'على الوجه'])
                ->columnSpan(['default' => 12, 'md' => 7]),
        ];
    }

    /** @return array<int, float> grams per unit, for the weight units only (g, kg…) */
    private static function massFactors(): array
    {
        return self::memo('ingredient_mass_units', fn () => MeasureUnit::query()->where('dimension', 'mass')
            ->whereNotNull('base_factor')->pluck('base_factor', 'id')->map(fn ($f) => (float) $f)->all());
    }

    /**
     * What the brand made itself, by key, for the product being written: its preparations ("كريمة
     * تمر · تحضيري" by "p12"), then its other products ("كرانولا · منتجي" by "m7"). Of that one
     * brand, and only for those who may write with them: its own people, and whoever approves its
     * recipes («كريمة تمر (تحضير خاص)»). One that is itself made with what is being written is not
     * there: it would be inside itself.
     *
     * @return array<string, string>
     */
    public static function ownOptions(mixed $livewire, ?string $search = null): array
    {
        $user = auth()->user();
        $brandId = self::typedBrand($livewire);
        if (! $user || ! $brandId) {
            return [];
        }

        $all = self::memo("ingredient_own.{$brandId}", function () use ($user, $brandId, $livewire) {
            $owns = self::ownsPreparationsOf($brandId);
            $approves = ! $user->isSuperAdmin() && ($user->allows(Access::NUTRITION_APPROVE) || $user->reviewsBrand($brandId));
            if (! $owns && ! $approves) {
                return [];
            }
            $written = self::recordOf($livewire);
            $within = $written instanceof Product ? app(MadeGraph::class)->uses([], [(int) $written->id]) : ['preparations' => [], 'products' => []];
            $named = fn (Builder $query, array $except, string $kind, string $suffix): array => $query->where('brand_id', $brandId)->whereKeyNot($except)
                ->orderBy('name')->pluck('name', 'id')->mapWithKeys(fn (string $name, int $id) => [Made::key($kind, $id) => $name.$suffix])->all();

            return $named(Preparation::query(), $within['preparations'], Made::PREPARATION, $owns ? ' · تحضيري' : ' (تحضير خاص)')
                + $named(Product::query(), [...$within['products'], ...($written instanceof Product ? [(int) $written->id] : [])], Made::PRODUCT, $owns ? ' · منتجي' : ' (منتج)');
        });

        return blank($search) ? $all : array_filter($all, fn (string $label) => str_contains(ArabicNormalizer::normalize($label), ArabicNormalizer::normalize($search)));
    }

    /**
     * The brand's products saved in the preparation being written, from when they were offered
     * there: it can still be saved with them, and no other is accepted.
     *
     * @return array<string, string> by key
     */
    private static function savedIn(mixed $livewire): array
    {
        $written = self::recordOf($livewire);

        return ! $written instanceof Preparation ? [] : self::memo("ingredient_saved.{$written->id}", fn () => Product::query()
            ->where('brand_id', $written->brand_id)
            ->whereIn('id', PreparationIngredient::query()->where('preparation_id', $written->id)->whereNotNull('product_id')->select('product_id'))
            ->pluck('name', 'id')->mapWithKeys(fn (string $name, int $id) => [Made::key(Made::PRODUCT, $id) => "{$name} (منتج)"])->all());
    }

    /**
     * Whose preparations and products the live numbers of this page may open (RecipeDraft::$brandId):
     * the brand of what is being written, or the one picked on the page when the person writes for
     * it. The picked one comes from the browser, so it counts only after that check.
     */
    public static function ownBrand(mixed $livewire): ?int
    {
        $brandId = self::typedBrand($livewire);

        return $brandId && ($brandId === (int) self::recordOf($livewire)?->brand_id || self::ownsPreparationsOf($brandId)) ? $brandId : null;
    }

    /**
     * The brand picked on the page. A preparation never moves to another, and one who only approves
     * a recipe has none to pick: it is the record's.
     */
    private static function typedBrand(mixed $livewire): int
    {
        $record = self::recordOf($livewire);

        return (int) match (true) {
            $record instanceof Preparation => $record->brand_id,
            $record !== null && ! auth()->user()?->can('update', $record) => $record->brand_id,
            default => data_get($livewire, 'data.brand_id') ?: ($record->brand_id ?? ProductCategoryResource::onlyBrandId()),
        };
    }

    /** The product, or the preparation, whose rows these are; null on a new one. */
    private static function recordOf(mixed $livewire): Product|Preparation|null
    {
        $record = method_exists($livewire, 'getRecord') ? $livewire->getRecord() : null;

        return $record instanceof Product || $record instanceof Preparation ? $record : null;
    }

    private static function ownsPreparationsOf(int $brandId): bool
    {
        $user = auth()->user();

        return $user !== null && $user->can('create', Preparation::class) && ($user->allows(Access::BRANDS_MANAGE_ALL) || $user->managesBrand($brandId));
    }

    /**
     * The name of one of these for whoever reads the row but may not write with it (the reviewer):
     * «كريمة تمر (تحضير خاص)», never its id (the owner's report: the reviewer saw "p1").
     */
    private static function ownLabel(string $key): ?string
    {
        return self::memo("ingredient_own_label.{$key}", function () use ($key) {
            $made = ($id = Made::id(Made::PRODUCT, $key)) !== null ? Product::query()->find($id) : Preparation::query()->find(Made::id(Made::PREPARATION, $key));

            return $made && auth()->user()?->can('view', $made) ? $made->name.($made instanceof Product ? ' (منتج)' : ' (تحضير خاص)') : null;
        });
    }

    /** @return array<int, string> every unit by its Arabic name, once per request */
    private static function units(): array
    {
        // غرام and كيلو first, then the household units by name, then the rare weights (ملغ، أونصة).
        return self::memo('ingredient_units', fn () => MeasureUnit::query()
            ->orderByRaw("case when code = 'g' then 0 when code = 'kg' then 1 when dimension = 'mass' then 3 else 2 end")->orderBy('name_ar')
            ->pluck('name_ar', 'id')->all());
    }

    /** A row the owner began: its ingredient, amount or unit is filled. */
    private static function started(Get $get): bool
    {
        return ! self::isBlank([
            'food_source_record_id' => $get('food_source_record_id'),
            'amount' => $get('amount'),
            'measure_unit_id' => $get('measure_unit_id'),
        ]);
    }

    /**
     * Nothing written in it yet: it is not saved, and nothing is missing from it.
     *
     * @param  array<string, mixed>  $row
     */
    public static function isBlank(array $row): bool
    {
        return blank($row['food_source_record_id'] ?? null) && blank($row['amount'] ?? null) && blank($row['measure_unit_id'] ?? null);
    }

    /** "= 400 غ" for a complete row, "⚠ …" with the reason when it cannot be weighed, "—" before. */
    private static function gramsText(Get $get, mixed $livewire): string
    {
        $conversion = self::conversion($get, $livewire);
        if ($conversion === null) {
            return '—';
        }

        if ($conversion->ok()) {
            return '= '.RecipeDiff::number((float) $conversion->grams).' غ';
        }

        // One short line the owner can act on; the full reason is the tooltip.
        return match ($conversion->status) {
            GramsConversion::AMBIGUOUS_PORTION => self::choicesFor($get) !== [] ? '→ اختار الحجم' : '⚠ اكتبه بالغرام',
            GramsConversion::INVALID_AMOUNT => '⚠ اكتب كمية أكبر من صفر',
            GramsConversion::INCOMPLETE_RECIPE => '⚠ وصفته ناقصة',
            default => '⚠ ما منعرف وزنها، اكتبه بالغرام',
        };
    }

    private static function conversion(Get $get, mixed $livewire): ?GramsConversion
    {
        if (! $get('food_source_record_id') || ! $get('measure_unit_id') || (float) $get('amount') <= 0) {
            return null;
        }
        // What the brand made is weighed in grams or kilos only (the owner's decisions 3a, 2a).
        if (self::isMade($get('food_source_record_id'))) {
            $factor = self::massFactors()[(int) $get('measure_unit_id')] ?? null;

            return match (true) {
                $factor === null => GramsConversion::failed(GramsConversion::UNKNOWN_UNIT, 'هالمكوّن بينكتب بالغرام أو الكيلو.'),
                ($why = self::unusable($get, $livewire)) !== null => GramsConversion::failed(GramsConversion::INCOMPLETE_RECIPE, $why),
                default => GramsConversion::converted((float) $get('amount') * $factor, GramsConversion::METHOD_MASS),
            };
        }
        // Asked for the weight, its colour and its tooltip: worked out once per row and request.
        $args = [(int) $get('food_source_record_id'), (int) $get('measure_unit_id'), (float) $get('amount'),
            $get('food_portion_id') ? (int) $get('food_portion_id') : null];

        return self::memo('ingredient_grams.'.implode('|', $args), fn () => app(GramsConverter::class)->resolve(...$args));
    }

    /**
     * Why the product on this row cannot be weighed yet: its own recipe is not complete. Asked for
     * all of the rows' products at once.
     */
    private static function unusable(Get $get, mixed $livewire): ?string
    {
        $product = Made::id(Made::PRODUCT, $get('food_source_record_id'));
        if ($product === null) {
            return null;
        }
        $rows = is_array($all = $get('../../ingredients')) ? $all : [];
        $ids = array_values(array_unique(array_filter([$product, ...array_map(
            fn (mixed $row) => is_array($row) ? Made::id(Made::PRODUCT, $row['food_source_record_id'] ?? null) : null, array_values($rows))])));
        sort($ids);
        $brandId = self::ownBrand($livewire);

        return self::memo("ingredient_unusable.{$brandId}.".implode('|', $ids), fn () => $brandId === null ? []
            : app(RecipeAnalysisService::class)->unusable($ids, $brandId))[$product] ?? null;
    }

    /** @return list<array{id:int, label:string, grams:float}> */
    private static function choicesFor(Get $get): array
    {
        [$recordId, $unitId] = [(int) $get('food_source_record_id'), (int) $get('measure_unit_id')];
        if (! $recordId || ! $unitId || self::isMade($get('food_source_record_id'))) {
            return [];
        }

        return self::memo("ingredient_choices.{$recordId}|{$unitId}", fn () => app(GramsConverter::class)->choices($recordId, $unitId));
    }

    /**
     * A value worked out once per request: a form asks for the same list or weight many times
     * while it renders (every row, every field of a row). Kept on the request itself, so never
     * across requests or tests.
     *
     * @template T
     *
     * @param  \Closure(): T  $make
     * @return T
     */
    private static function memo(string $key, \Closure $make): mixed
    {
        $memo = request()->attributes;
        if (! $memo->has($key)) {
            $memo->set($key, $make());
        }

        return $memo->get($key);
    }

    /** What the usual rules give without a chosen size (null until record and unit are set). */
    private static function autoConversion(Get $get): ?GramsConversion
    {
        if (! $get('food_source_record_id') || ! $get('measure_unit_id') || self::isMade($get('food_source_record_id'))) {
            return null;
        }

        [$recordId, $unitId] = [(int) $get('food_source_record_id'), (int) $get('measure_unit_id')];

        return self::memo("ingredient_auto.{$recordId}|{$unitId}", fn () => app(GramsConverter::class)->resolve($recordId, $unitId, 1));
    }

    /** A new ingredient or unit starts on the size the usual rules pick (the default), or empty. */
    private static function presetPortion(Get $get, Set $set): void
    {
        $ids = array_column(self::choicesFor($get), 'id');
        $auto = $ids ? self::autoConversion($get)?->portionId : null;

        $set('food_portion_id', in_array($auto, $ids, true) ? $auto : null);
    }

    /**
     * Approved records by food name, and within a food the most trusted source first
     * (data_sources.priority: Foundation before SR Legacy). A search matches the Arabic and
     * English names and the food's aliases, whatever the spelling ("ارز" finds "أرز").
     *
     * @return array<int, string> plain text, or HTML with each source's note under its name
     */
    public static function options(?string $search = null, bool $withNotes = false): array
    {
        $options = [];
        $records = FoodSourceRecord::query()
            ->join('foods', 'foods.id', '=', 'food_source_records.food_id')
            ->join('data_sources', 'data_sources.id', '=', 'food_source_records.data_source_id')
            ->where('food_source_records.status', FoodSourceStatus::Active)
            ->when(filled($search), fn (Builder $query) => $query->where(fn (Builder $query) => ArabicSearch::constrain($query, ['foods.name_ar', 'foods.name_en'], $search)
                ->orWhereHas('food.aliases', fn (Builder $alias) => ArabicSearch::constrain($alias, ['name_ar', 'name_en'], $search))))
            ->orderBy('foods.name_ar')
            ->orderBy('data_sources.priority')
            ->orderBy('food_source_records.id')
            ->select('food_source_records.*')
            ->with(['food', 'foodForm', 'dataSource', 'nutrientValues' => fn ($q) => $q
                ->whereHas('nutrient', fn (Builder $n) => $n->whereIn('code', array_keys(self::CORE)))
                ->with('nutrient:id,code')])
            ->limit(filled($search) ? 50 : 1000)
            ->get();

        // The source is named only where two records share a food and form (Foundation, SR Legacy).
        $shared = [];
        foreach ($records as $record) {
            $key = $record->getAttribute('food_id').'|'.$record->getAttribute('food_form_id');
            $shared[$key] = ($shared[$key] ?? 0) + 1;
        }
        foreach ($records as $record) {
            $key = $record->getAttribute('food_id').'|'.$record->getAttribute('food_form_id');
            $label = self::labelFor($record, $shared[$key] > 1);
            $options[(int) $record->getKey()] = $withNotes ? self::withNote($label, $record) : $label;
        }

        return $options;
    }

    /**
     * The name with the source's note under it, as HTML (the owner's request): two records of a
     * food may share its form and source, and only the note says which is cooked with salt.
     */
    private static function withNote(string $label, FoodSourceRecord $r): string
    {
        // The space keeps the name and the note two words for a screen reader.
        return e($label).implode('', array_map(
            fn (string $part) => ' <span class="ns-opt-note" dir="auto">'.e($part).'</span>',
            SourceNote::parts($r->notes)));
    }

    /** "عدس — نيء", with its source when another record shares the food and form. */
    public static function labelFor(FoodSourceRecord $r, bool $withSource = false): string
    {
        $label = $r->foodForm ? "{$r->food?->name_ar} — {$r->foodForm->name_ar}" : (string) $r->food?->name_ar;
        if ($withSource) {
            $label .= ' ('.SourceNote::source((string) $r->dataSource?->name).')';
        }
        $missing = self::missingCore($r);

        return $missing ? $label.' · ناقص: '.implode('، ', $missing) : $label;
    }

    /**
     * Which of the four core values the record lacks. Missing calories alone do not count:
     * they are calculated from protein, fat and carbohydrate (NutrientGapFiller).
     *
     * @return list<string>
     */
    private static function missingCore(FoodSourceRecord $r): array
    {
        $r->loadMissing(['nutrientValues.nutrient:id,code']);
        $present = $r->nutrientValues->pluck('nutrient.code')->all();
        $missing = array_diff_key(self::CORE, array_flip($present));

        if (array_keys($missing) === ['energy_kcal']) {
            return [];
        }

        return array_values($missing);
    }
}
