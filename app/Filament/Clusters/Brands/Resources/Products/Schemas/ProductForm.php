<?php

namespace App\Filament\Clusters\Brands\Resources\Products\Schemas;

use App\Auth\BrandScope;
use App\Enums\BrandKind;
use App\Enums\NutritionApprovalStatus;
use App\Enums\ServingUnit;
use App\Filament\Clusters\Brands\Resources\Brands\BrandResource;
use App\Filament\Clusters\Brands\Resources\Categories\ProductCategoryResource;
use App\Filament\Clusters\Brands\Resources\Preparations\PreparationResource;
use App\Filament\Clusters\Brands\Resources\Products\ProductResource;
use App\Filament\Support\ImageUpload;
use App\Livewire\ReviewNotesPanel;
use App\Models\Brand;
use App\Models\Preparation;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Rules\SyrianPrice;
use App\Services\Brands\BrandNutritionist;
use App\Services\Nutrition\RecipeAnalysisService;
use App\Services\Nutrition\RecipePreview;
use App\Support\Amount;
use App\Support\SyrianPounds;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\JsContent;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\Rule;

class ProductForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                // Where the dish stands: a path to read, not a status to pick (the owner's request).
                View::make('filament.clusters.brands.components.product-steps')
                    ->viewData(fn ($record, Get $get) => self::stepsOf($record, $get('brand_id'))),
                // First on the page, so a brand owner opening it from a notification sees it at once.
                Section::make('ملاحظات المراجعة')
                    ->icon('heroicon-o-chat-bubble-left-right')
                    ->visible(fn ($record) => $record
                        && ($record->reviewNotes()->exists() || auth()->user()?->can('sendReviewNote', $record)))
                    ->components([
                        Livewire::make(ReviewNotesPanel::class, fn ($record) => ['productId' => $record->id]),
                    ]),
                Section::make('١. الطبق')
                    ->description('اسمه وصورته متل ما بيشوفهن الزبون.')
                    ->columns(2)
                    ->components(self::dishFields()),
                ...self::recipeSteps(),
                self::priceStep(),
                // The result, filling in while the owner types: what one plate holds, and what is missing.
                Section::make(fn (Get $get) => 'شو في ب'.self::unitOf($get('recipe.serving_unit'))->one().'؟')
                    ->icon('heroicon-o-calculator')
                    ->components([
                        View::make('filament.clusters.brands.components.recipe-preview')
                            ->viewData(fn (Get $get, $record) => ['preview' => app(RecipePreview::class)->of($get('recipe')), 'approved' => self::statusOf($record) === NutritionApprovalStatus::Approved]),
                    ]),
                self::officialAnalysis(),
            ]);
    }

    /** @return list<Component|Field> */
    private static function dishFields(): array
    {
        return [
            Select::make('brand_id')
                ->label('المطعم أو البراند')
                // Offered: the brands the user may see (the nutritionist reads every product's
                // brand). Accepted on save: only the brands the user manages (rules below).
                ->relationship('brand', 'name', modifyQueryUsing: fn ($query) => BrandScope::brands($query, readOnly: true))
                ->arabicSearch(fn ($query) => BrandScope::brands($query, readOnly: true))
                ->rules(fn () => ($ids = BrandScope::brandIds(auth()->user())) === null ? [] : [Rule::in($ids)])
                // A brand owner with a single brand does not have to pick it, nor see the field.
                ->default(fn () => count($ids = BrandScope::brandIds(auth()->user()) ?? []) === 1 ? $ids[0] : null)
                ->extraFieldWrapperAttributes(fn () => BrandResource::ownBrandId() ? ['style' => 'display: none'] : [])
                ->required()
                ->searchable()
                ->preload()
                ->native(false)
                ->live()
                ->afterStateUpdated(fn (Set $set) => $set('category_id', null))
                ->columnSpanFull(),
            TextInput::make('name')
                ->label('اسم الطبق')
                ->placeholder('مثلاً: مجدرة بالبرغل')
                ->required()
                ->maxLength(255),
            // The menu section: one of the chosen brand's own (the owner's decisions 1a 2a 3a).
            Select::make('category_id')
                ->label('القسم بالمنيو')
                ->placeholder('بلا قسم')
                ->relationship('category', 'name', modifyQueryUsing: fn ($query, Get $get) => $query
                    ->where('brand_id', $get('brand_id') ?? 0)->menuOrder())
                ->rules(fn (Get $get) => [Rule::exists('product_categories', 'id')->where('brand_id', $get('brand_id') ?? 0)])
                ->disabled(fn (Get $get) => blank($get('brand_id')))
                ->native(false)
                ->createOptionForm(fn (Get $get) => [ProductCategoryResource::nameField(fn () => $get('brand_id'))])
                ->createOptionUsing(function (array $data, Get $get): int {
                    $brandId = (int) $get('brand_id');
                    $allowed = BrandScope::brandIds(auth()->user());
                    abort_unless($brandId && ($allowed === null || in_array($brandId, $allowed, true)), 403);

                    $category = new ProductCategory(['name' => $data['name']]);
                    $category->brand_id = $brandId;
                    $category->sort_order = (int) ProductCategory::where('brand_id', $brandId)->max('sort_order') + 1;
                    $category->save();

                    return $category->getKey();
                }),
            self::imageField(),
            Textarea::make('description')
                ->label('وصف قصير')
                ->placeholder('شو بيميّزه؟ سطر أو سطرين للزبون.')
                ->rows(3),
            Toggle::make('eaten_with_bread')
                ->label('بيتاكل مع خبز')
                ->default(false),
            Toggle::make('is_active')
                ->label('ظاهر بالموقع')
                ->default(true),
        ];
    }

    /** The status strip's input: the product read with its approval data (null while creating). */
    private static function statusOf(mixed $record): ?NutritionApprovalStatus
    {
        if (! $record instanceof Product) {
            return null;
        }
        $product = NutritionApprovalStatus::withApprovalData(Product::query())->find($record->getKey());

        return $product instanceof Product ? NutritionApprovalStatus::of($product) : null;
    }

    /**
     * Where the dish stands and who has it: the client's own nutritionist by name, or the
     * reviewers. A recipe still missing something was sent to nobody yet, so it says what is left.
     *
     * @param  mixed  $brandId  the restaurant picked on a new product: it already knows who will approve it
     * @return array{status: ?NutritionApprovalStatus, missing: list<string>, nutritionist: ?string, place: string, approver: bool, hidden: ?string}
     */
    private static function stepsOf(mixed $record, mixed $brandId = null): array
    {
        $status = self::statusOf($record);
        $brand = $record instanceof Product ? $record->loadMissing('brand')->brand
            : ($brandId ? BrandScope::brands(Brand::query(), readOnly: true)->find((int) $brandId) : null);
        $nutritionist = $brand instanceof Brand ? app(BrandNutritionist::class)->of($brand) : null;

        return [
            'status' => $status,
            'missing' => $status?->needsReview() ? app(RecipeAnalysisService::class)->missing(Product::query()->findOrFail($record->getKey())) : [],
            'nutritionist' => $nutritionist ? BrandNutritionist::nameOf($nutritionist) : null,
            'place' => $brand instanceof Brand && $brand->kind === BrandKind::Brand ? 'براندك' : 'مطعمك',
            'approver' => $record instanceof Product && (auth()->user()?->can('approveNutrition', $record) ?? false),
            'hidden' => $record instanceof Product ? $record->hiddenBy() : null,
        ];
    }

    /**
     * "٢. شو فيه؟" and "٣. الطبخة": the recipe on the product page itself (the owner's request),
     * saved with the product. Shared with the platform kitchen's dishes (KitchenDishResource).
     *
     * @return list<Group>
     */
    public static function recipeSteps(): array
    {
        return [
            Group::make([
                Section::make('٢. شو فيه؟')
                    ->description('كل مكوّن بكميته متل ما بتطبخه. الوزن بيطلع لحاله.')
                    // A preparation the dish needs (كريمة تمر) is made once on its own page and
                    // then picked here like a food ("· تحضيري"). Restaurants and brands only.
                    ->headerActions([
                        Action::make('newPreparation')
                            ->label('تحضير جديد')
                            ->icon(Heroicon::OutlinedPlus)
                            ->link()
                            // Same tab, with the way back to this product (the owner's request);
                            // unsaved changes here are guarded by the panel's leave-page alert.
                            ->url(fn ($livewire) => PreparationResource::getUrl('create', ['return' => ($product = $livewire->getRecord()) instanceof Product
                                ? ProductResource::getUrl('edit', ['record' => $product]) : ProductResource::getUrl('create')]))
                            ->visible(fn () => (bool) auth()->user()?->can('create', Preparation::class)),
                    ])
                    ->components([IngredientRows::repeater()]),
                Section::make('٣. الطبخة')
                    ->columns(2)
                    ->components([
                        // What one serving is (the owner's decision 6a): the site then says "نص
                        // الصحن" or "قطعتين" instead of "نص الحصة".
                        ToggleButtons::make('serving_unit')
                            ->label('شو بتبيع؟')
                            ->options(ServingUnit::options())
                            ->default(ServingUnit::Plate->value)
                            ->inline()
                            ->live()
                            ->required()
                            ->in(array_keys(ServingUnit::options()))
                            ->helperText('القطعة بتنعدّ (كوكيز، بار)، والباقي بينقسم (نص الصحن).')
                            ->columnSpanFull(),
                        TextInput::make('servings')
                            ->label(fn (Get $get) => 'كم '.self::unitOf($get('serving_unit'))->getLabel().' بتطلع الطبخة؟')
                            ->numeric()
                            ->inputMode('decimal')
                            ->step('any')
                            ->default(1)
                            ->minValue(0.5)
                            ->maxValue(9999)
                            ->live(onBlur: true)
                            ->required()
                            ->helperText(fn (Get $get) => self::servingHint($get('servings'), $get('weight_after_cooking_g'), self::unitOf($get('serving_unit')))),
                        TextInput::make('weight_after_cooking_g')
                            ->label('كم بتوزن الطبخة كلها بعد الطبخ؟')
                            ->numeric()
                            ->inputMode('decimal')
                            ->minValue(0)
                            ->suffix('غرام')
                            ->live(onBlur: true)
                            ->helperText('زِن القدر فاضي وبعدين مليان، والفرق هو وزن الطبخة.'),
                    ]),
            ])->relationship('recipe'),
        ];
    }

    /**
     * "٤. السعر": what the unit picked in "شو بتبيع؟" is sold for. Kept on the product, not on
     * its recipe, so a new price never sends an approved meal back (the owner's rule).
     */
    private static function priceStep(): Section
    {
        return Section::make('٤. السعر')
            ->columns(2)
            ->components([
                TextInput::make('price')
                    ->label(fn (Get $get) => 'سعر '.self::unitOf($get('recipe.serving_unit'))->definite())
                    ->placeholder('مثلاً: 350')
                    // Text, not a number box: Arabic digits are accepted, and a scroll over it changes nothing.
                    ->inputMode('numeric')
                    ->autocomplete(false)
                    ->suffix(SyrianPounds::UNIT)
                    // Filament checks a text field with "string", and a saved price comes back as a number.
                    ->formatStateUsing(fn (?int $state) => $state === null ? null : (string) $state)
                    ->rules([new SyrianPrice])
                    ->dehydrateStateUsing(fn (mixed $state) => SyrianPounds::read($state) ?: null)
                    // As it is typed, in the browser alone: an old price typed by habit is seen at once.
                    ->helperText(JsContent::make(<<<'JS'
                        ((typed) => {
                            const digits = String(typed ?? '').replace(/[٠-٩]/g, (d) => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/[,٬،\s]/g, '')
                            const price = /^\d{1,9}$/.test(digits) ? Number(digits) : 0

                            return price > 0
                                ? `${price.toLocaleString('en')} ليرة جديدة = ${(price * 100).toLocaleString('en')} قديمة`
                                : 'بالليرة السورية الجديدة. إذا تركته فاضي، ما بيطلع سعر بالموقع.'
                        })($state)
                        JS)),
            ]);
    }

    /**
     * The kitchen dish form's recipe part: the same steps, its picture and the official analysis.
     *
     * @return list<Group|Section>
     */
    public static function recipeSections(): array
    {
        return [
            ...self::recipeSteps(),
            Section::make('الصورة')->components([self::imageField()]),
            self::officialAnalysis(),
        ];
    }

    /** "كل صحن = 218 غ" once both numbers are written; fractions are fine (8.5). */
    public static function servingHint(mixed $servings, mixed $weight, ServingUnit $unit = ServingUnit::Plate): string
    {
        $hint = 'الكسور مقبولة (8.5).';
        if (is_numeric($servings) && is_numeric($weight) && (float) $servings > 0 && (float) $weight > 0) {
            $hint .= ' '.$unit->one().' = '.Amount::short((float) $weight / (float) $servings, 0).' غ.';
        }

        return $hint;
    }

    private static function unitOf(mixed $value): ServingUnit
    {
        return $value instanceof ServingUnit ? $value : (ServingUnit::tryFrom((string) $value) ?? ServingUnit::Plate);
    }

    private static function imageField(): FileUpload
    {
        return ImageUpload::apply(FileUpload::make('img'))
            ->label('صورة الطبق')
            ->disk('public')
            ->directory('products')
            ->imageEditor();
    }

    private static function officialAnalysis(): Section
    {
        return Section::make('القيم الرسمية المعتمدة')
            ->visible(fn ($record) => $record && $record->nutrientValues()->exists())
            ->collapsed()
            ->components([
                View::make('filament.clusters.brands.components.product-analysis-summary')
                    ->viewData(fn ($record) => ['product' => $record]),
            ]);
    }
}
