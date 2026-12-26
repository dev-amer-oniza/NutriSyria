<?php

namespace App\Services\Nutrition;

use App\Data\Nutrition\RecipeDraft;
use App\Data\Nutrition\RecipeLine;
use App\Enums\ConfidenceLevel;
use App\Enums\FoodSourceStatus;
use App\Enums\NutrientValueMethod;
use App\Enums\ServingUnit;
use App\Exceptions\RecipeNotApprovable;
use App\Models\DataSource;
use App\Models\FoodNutrientValue;
use App\Models\FoodSourceRecord;
use App\Models\MeasureUnit;
use App\Models\Nutrient;
use App\Models\Preparation;
use App\Models\PreparationIngredient;
use App\Models\Product;
use App\Models\ProductRecipe;
use App\Models\ProductRecipeIngredient;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Database-aware wrapper around the pure RecipeCalculator. Analyze (read-only, safe to call
 * anytime) is separate from Approve (writes the official value) — same "preview, then
 * confirm" shape as the import pipeline's validate()/commit()/approve() split.
 *
 * Scoped to brand products for now, as agreed — a future AnalyzeGeneralRecipeService for
 * dishes will share RecipeCalculator/GramsConverter but have its own thin DB wrapper, since
 * general recipes live in a different section with their own screen.
 */
final class RecipeAnalysisService
{
    /** What a dish lacks while nobody said which allergens it holds (Product::$allergens). */
    public const ALLERGENS = 'مسبّبات الحساسية';

    public function __construct(
        private readonly RecipeCalculator $calculator = new RecipeCalculator,
        private readonly GramsConverter $gramsConverter = new GramsConverter,
        private readonly NutrientGapFiller $gapFiller = new NutrientGapFiller,
        private readonly RecipeSnapshots $snapshots = new RecipeSnapshots,
    ) {}

    public function analyze(Product $product): RecipeAnalysisResult
    {
        return $this->analyzeDraft($this->draftOf($product));
    }

    /**
     * What the saved dish still lacks before it can be approved, in the owner's words: empty
     * when it is complete.
     *
     * @return list<string>
     */
    public function missing(Product $product): array
    {
        return $this->missingMany(new EloquentCollection([$product]))[(int) $product->getKey()];
    }

    /**
     * The same for many saved dishes, in a fixed number of queries: the foods are weighed, their
     * values are not read.
     *
     * @param  EloquentCollection<int, Product>  $products  loaded with their allergens
     * @return array<int, list<string>> by product id
     */
    public function missingMany(EloquentCollection $products): array
    {
        $results = $this->analyzeDrafts($this->draftsOf($products), withValues: false);

        $out = [];
        foreach ($products as $product) {
            $out[(int) $product->getKey()] = [
                ...self::missingFrom($results[(int) $product->getKey()] ?? null),
                ...($product->allergens === null ? [self::ALLERGENS] : []),
            ];
        }

        return $out;
    }

    /** @return list<string> what stops the numbers of this analysis (null: a recipe with no foods) from being official */
    public static function missingFrom(?RecipeAnalysisResult $result): array
    {
        if ($result === null) {
            return ['المكوّنات'];
        }
        $missing = array_map(
            fn (string $label) => "وزن «{$label}»",
            array_values(array_unique(array_column($result->unconvertedIngredients, 'label'))),
        );

        return $result->hasWeightAfterCooking() ? $missing : [...$missing, 'وزن الطبخة بعد الطبخ'];
    }

    /**
     * Many products' saved recipes analysed together, in a fixed number of queries (the approvals
     * table). A product whose recipe has no foods yet is left out.
     *
     * @param  EloquentCollection<int, Product>  $products
     * @param  array<int, array{weight: ?float, lines: list<RecipeLine>}>  $typed  preparations by id, read as they are being written rather than as saved
     * @return array<int, RecipeAnalysisResult> by product id
     */
    public function analyzeMany(EloquentCollection $products, array $typed = []): array
    {
        return $this->analyzeDrafts($this->draftsOf($products), typed: $typed);
    }

    /**
     * @param  EloquentCollection<int, Product>  $products
     * @return array<int, RecipeDraft> by product id, only those with foods
     */
    private function draftsOf(EloquentCollection $products): array
    {
        $out = [];
        $brands = $products->pluck('brand_id', 'id');
        $recipes = ProductRecipe::query()->whereIn('product_id', $products->modelKeys())
            ->with(['ingredients' => fn ($lines) => $lines->orderBy('id')])->get();
        foreach ($recipes as $recipe) {
            if ($recipe->ingredients->isNotEmpty()) {
                $out[(int) $recipe->product_id] = self::draft($recipe, $recipe->ingredients, (int) $brands[$recipe->product_id]);
            }
        }

        return $out;
    }

    /** A product's saved recipe, as the analysis reads it. */
    public function draftOf(Product $product): RecipeDraft
    {
        $recipe = $product->loadMissing('recipe')->recipe;
        if (! $recipe) {
            throw new RuntimeException("Product #{$product->id} has no recipe row (should be auto-created on product creation).");
        }

        return self::draft($recipe, $recipe->ingredients()->orderBy('sort_order')->orderBy('id')->get(), (int) $product->brand_id);
    }

    /** @param  EloquentCollection<int, ProductRecipeIngredient>  $lines */
    private static function draft(ProductRecipe $recipe, EloquentCollection $lines, int $brandId): RecipeDraft
    {
        return new RecipeDraft(
            lines: $lines
                ->map(fn (ProductRecipeIngredient $i) => new RecipeLine(
                    recordId: (int) $i->food_source_record_id,
                    unitId: (int) $i->measure_unit_id,
                    amount: (float) $i->amount,
                    portionId: $i->food_portion_id !== null ? (int) $i->food_portion_id : null,
                    addedAfterCooking: (bool) $i->is_added_after_cooking,
                    preparationId: $i->preparation_id !== null ? (int) $i->preparation_id : null,
                ))->all(),
            servings: (float) $recipe->servings,
            weightBeforeCookingG: $recipe->weight_before_cooking_g !== null ? (float) $recipe->weight_before_cooking_g : null,
            weightAfterCookingG: $recipe->weight_after_cooking_g !== null ? (float) $recipe->weight_after_cooking_g : null,
            brandId: $brandId,
        );
    }

    /**
     * Any recipe, saved or not. A fixed number of queries whatever the number of lines: the
     * records, their donors, their values, the nutrients and the gram conversions are each
     * loaded once for the whole recipe.
     */
    public function analyzeDraft(RecipeDraft $draft): RecipeAnalysisResult
    {
        if ($draft->lines === []) {
            throw new RecipeNotApprovable('الوصفة لا تحتوي أي مكوّنات بعد.');
        }

        return $this->analyzeDrafts([$draft])[0];
    }

    /**
     * Several recipes, each with foods, loading what they share once: a page of recipes costs no
     * more queries than one.
     *
     * @template TKey of int
     *
     * @param  array<TKey, RecipeDraft>  $drafts
     * @param  bool  $withValues  false: only weigh the foods (what is missing), without their nutrients
     * @param  array<int, array{weight: ?float, lines: list<RecipeLine>}>  $typed
     * @return array<TKey, RecipeAnalysisResult>
     */
    private function analyzeDrafts(array $drafts, bool $withValues = true, array $typed = []): array
    {
        if ($drafts === []) {
            return [];
        }
        $allLines = array_merge(...array_map(fn (RecipeDraft $draft) => $draft->lines, array_values($drafts)));

        // A brand's preparation (كريمة تمر) is opened into its own foods: they are weighed,
        // gap-filled and counted like any line, scaled to the grams the product uses of it.
        $preparations = $this->preparationsOf($drafts, $allLines);
        foreach (array_intersect_key($typed, $preparations) as $id => $draft) {
            $preparations[$id] = [...$preparations[$id], ...$draft];
        }
        $recordLines = array_values(array_filter($allLines, fn (RecipeLine $l) => ! $l->isPreparation()));
        foreach ($preparations as $prep) {
            array_push($recordLines, ...$prep['lines']);
        }

        // Each record with its names, in one query.
        $records = FoodSourceRecord::query()
            ->join('foods', 'foods.id', '=', 'food_source_records.food_id')
            ->join('data_sources', 'data_sources.id', '=', 'food_source_records.data_source_id')
            ->leftJoin('food_forms', 'food_forms.id', '=', 'food_source_records.food_form_id')
            ->whereKey(array_unique(array_map(fn (RecipeLine $l) => $l->recordId, $recordLines)))
            ->get(['food_source_records.id', 'food_source_records.food_id', 'food_source_records.food_form_id',
                'foods.name_ar as food_name', 'food_forms.name_ar as form_name', 'data_sources.name as source_name'])
            ->keyBy('id');
        $donorsByRecord = $withValues ? $this->donorsFor($records->values()) : collect();

        /** @var array<int, array<int, array{amount: float, unit: string}>> $values by record, then nutrient */
        $values = [];
        if ($withValues) {
            $rows = FoodNutrientValue::query()
                ->whereIn('food_source_record_id', $records->keys()->merge($donorsByRecord->flatten(1)->pluck('id'))->unique())
                ->whereNotNull('amount_per_100g')
                ->toBase()->get(['food_source_record_id', 'nutrient_id', 'amount_per_100g', 'unit']);
            foreach ($rows as $v) {
                $values[(int) $v->food_source_record_id][(int) $v->nutrient_id] = ['amount' => (float) $v->amount_per_100g, 'unit' => (string) $v->unit];
            }
        }

        $nutrientDefs = $withValues ? $this->nutrientDefs() : [];
        $idByCode = array_column($nutrientDefs, 'id', 'code');
        $resolved = $this->gramsConverter->resolveMany(array_map(fn (RecipeLine $l) => $l->toConversion(), $recordLines));
        $conversionOf = new \SplObjectStorage;
        foreach ($recordLines as $i => $line) {
            $conversionOf[$line] = $resolved[$i];
        }
        // The chosen record's own values; what it does not report is filled from the same
        // food and form in the other approved sources (see NutrientGapFiller). Once per record: oil
        // and salt are in most recipes of a page.
        $filled = [];
        $nutrientsOf = function (RecipeLine $line) use (&$filled, $values, $donorsByRecord, $idByCode, $withValues): array {
            return ! $withValues ? [] : $filled[$line->recordId] ??= $this->gapFiller->fill(
                $values[$line->recordId] ?? [],
                $donorsByRecord->get($line->recordId, collect())
                    ->map(fn (array $d) => ['source' => $d['source'], 'values' => $values[$d['id']] ?? []])
                    ->all(),
                $idByCode,
            );
        };
        $about = fn (RecipeLine $line): array => [
            'food' => $records->get($line->recordId)?->getAttribute('food_name') ?? "سجل #{$line->recordId}",
            'form' => $records->get($line->recordId)?->getAttribute('form_name'),
            'source' => $records->get($line->recordId)?->getAttribute('source_name'),
        ];

        return array_map(function (RecipeDraft $draft) use ($preparations, $conversionOf, $nutrientsOf, $about, $nutrientDefs): RecipeAnalysisResult {
            $lines = [];
            foreach ($draft->lines as $row => $line) {
                if ($line->isPreparation()) {
                    $prep = $preparations[$line->preparationId] ?? null;
                    // Another brand's is answered like one that does not exist.
                    foreach ($this->openPreparation($line, $prep !== null && $prep['brand'] === $draft->brandId ? $prep : null, $conversionOf, $nutrientsOf, $about) as $part) {
                        $lines[] = [...$part, 'row' => $row, 'preparation' => true];
                    }

                    continue;
                }
                $conversion = $conversionOf[$line];
                $food = $about($line);

                $lines[] = [
                    ...$food,
                    'row' => $row,
                    'label' => $food['food'],
                    // null = not convertible: the calculator reports the line and blocks approval
                    // instead of counting it as zero grams.
                    'grams' => $conversion->grams,
                    'problem' => $conversion->message,
                    'is_added_after_cooking' => $line->addedAfterCooking,
                    'nutrients' => $nutrientsOf($line),
                ];
            }

            return $this->calculator->calculate(
                ingredients: $lines,
                nutrientDefs: $nutrientDefs,
                weightBeforeCookingG: $draft->weightBeforeCookingG,
                weightAfterCookingG: $draft->weightAfterCookingG,
                servings: $draft->servings,
            );
        }, $drafts);
    }

    /**
     * The preparations these recipes use, each only from the brand of a recipe here, with their
     * foods: two queries whatever their number.
     *
     * @param  array<int, RecipeDraft>  $drafts
     * @param  list<RecipeLine>  $recipeLines  all of their lines
     * @return array<int, array{brand: int, name: string, weight: ?float, lines: list<RecipeLine>, units: Collection<int, MeasureUnit>}>
     */
    private function preparationsOf(array $drafts, array $recipeLines): array
    {
        $ids = array_values(array_unique(array_filter(array_map(fn (RecipeLine $l) => $l->preparationId, $recipeLines))));
        if ($ids === []) {
            return [];
        }
        $units = MeasureUnit::query()->whereKey(array_unique(array_map(fn (RecipeLine $l) => $l->unitId, $recipeLines)))->get(['id', 'dimension', 'base_factor'])->keyBy('id');

        $out = [];
        $brands = array_values(array_unique(array_filter(array_map(fn (RecipeDraft $draft) => $draft->brandId, $drafts))));
        foreach (Preparation::with('ingredients')->whereIn('brand_id', $brands)->whereKey($ids)->get() as $prep) {
            $out[$prep->id] = [
                'brand' => (int) $prep->brand_id,
                'name' => $prep->name,
                'weight' => $prep->weight_after_g !== null && (float) $prep->weight_after_g > 0 ? (float) $prep->weight_after_g : null,
                'lines' => $prep->ingredients->map(fn (PreparationIngredient $i) => new RecipeLine(
                    recordId: (int) $i->food_source_record_id,
                    unitId: (int) $i->measure_unit_id,
                    amount: (float) $i->amount,
                    portionId: $i->food_portion_id !== null ? (int) $i->food_portion_id : null,
                ))->all(),
                'units' => $units,
            ];
        }

        return $out;
    }

    /**
     * A preparation line as the calculator reads it: each of its foods, under the
     * preparation's name ("من أين السكريات؟ كريمة تمر"), scaled to the grams used. Weighed in
     * grams only (the owner's decision 3a); a food in it that cannot be weighed blocks the line.
     *
     * @return list<array{label: string, grams: ?float, problem?: ?string, is_added_after_cooking: bool, nutrients: array}>
     */
    private function openPreparation(RecipeLine $line, ?array $prep, \SplObjectStorage $conversionOf, \Closure $nutrientsOf, \Closure $about): array
    {
        $blocked = fn (string $label, string $problem) => [['label' => $label, 'grams' => null, 'problem' => $problem,
            'is_added_after_cooking' => $line->addedAfterCooking, 'nutrients' => []]];

        if ($prep === null) {
            return $blocked('تحضير محذوف', 'هذا التحضير لم يعد موجوداً.');
        }
        $unit = $prep['units']->get($line->unitId);
        if ($unit === null || $unit->dimension !== 'mass' || (float) $unit->base_factor <= 0) {
            return $blocked($prep['name'], 'اكتب كمية التحضير بالغرام أو الكيلو.');
        }
        if ($prep['lines'] === []) {
            return $blocked($prep['name'], 'التحضير بلا مكوّنات بعد.');
        }

        $parts = [];
        foreach ($prep['lines'] as $sub) {
            $conversion = $conversionOf[$sub];
            if ($conversion->grams === null) {
                return $blocked($prep['name'], $about($sub)['food'].': '.$conversion->message);
            }
            $parts[] = [$sub, (float) $conversion->grams];
        }
        $raw = array_sum(array_column($parts, 1));
        $batch = $prep['weight'] ?? $raw;
        if ($batch <= 0) {
            return $blocked($prep['name'], 'وزن التحضير صفر.');
        }

        $scale = ($line->amount * (float) $prep['units']->get($line->unitId)->base_factor) / $batch;

        return array_map(fn (array $part) => [
            ...$about($part[0]),
            'label' => $prep['name'],
            'grams' => $part[1] * $scale,
            // Cooked down (or with water added) it weighs what the recipe says it uses, not its raw foods.
            'weighs' => $raw > 0 ? $part[1] * $scale * $batch / $raw : 0.0,
            'problem' => null,
            'is_added_after_cooking' => $line->addedAfterCooking,
            'nutrients' => $nutrientsOf($part[0]),
        ], $parts);
    }

    /**
     * The active nutrients, in display order. Seed data that changes only with a deploy, so it
     * is cached (a minute is enough to take the query off every analysis).
     *
     * @return list<array{id: int, code: string, name_ar: string, unit: string, is_core: bool, display_order: int}>
     */
    private function nutrientDefs(): array
    {
        return Cache::remember('nutrition.nutrient_defs', 60, fn () => Nutrient::query()
            ->where('is_active', true)
            ->orderBy('display_order')
            ->get()
            ->map(fn (Nutrient $n) => [
                'id' => (int) $n->id, 'code' => $n->code, 'name_ar' => $n->name_ar,
                'unit' => $n->unit, 'is_core' => (bool) $n->is_core, 'display_order' => (int) $n->display_order,
            ])
            ->all());
    }

    /**
     * For each chosen record: the OTHER approved records of the same food in the same form
     * (both form-less counts as the same form), best data source first. Never another form:
     * boiled chickpeas do not borrow from raw ones.
     *
     * @param  SupportCollection<int, FoodSourceRecord>  $records
     * @return SupportCollection<int, SupportCollection<int, array{id: int, source: string}>>
     */
    private function donorsFor(SupportCollection $records): SupportCollection
    {
        if ($records->isEmpty()) {
            return collect();
        }

        $candidates = FoodSourceRecord::query()
            ->join('data_sources', 'data_sources.id', '=', 'food_source_records.data_source_id')
            ->whereIn('food_source_records.food_id', $records->pluck('food_id')->unique())
            ->where('food_source_records.status', FoodSourceStatus::Active->value)
            ->where('data_sources.is_active', true)
            ->orderBy('data_sources.priority')
            ->orderBy('food_source_records.id')
            ->get(['food_source_records.id', 'food_source_records.food_id', 'food_source_records.food_form_id', 'data_sources.name as source_name']);

        return $records->mapWithKeys(fn (FoodSourceRecord $r) => [$r->id => $candidates
            ->filter(fn ($c) => (int) $c->id !== (int) $r->id
                && (int) $c->food_id === (int) $r->food_id
                && self::formKey($c->food_form_id) === self::formKey($r->food_form_id))
            ->map(fn ($c) => ['id' => (int) $c->id, 'source' => (string) $c->source_name])
            ->values()]);
    }

    /** Where the stored number's parts came from, for anyone reading the product's values later. */
    private static function provenanceNote(array $row): ?string
    {
        $parts = [];
        if ($row['missing_from']) {
            $parts[] = 'ناقص من: '.implode('، ', array_unique($row['missing_from']));
        }
        if ($row['borrowed'] ?? []) {
            $parts[] = 'مستعار من مصدر آخر لنفس الغذاء والشكل: '.implode('، ', array_map(
                fn (string $label, string $source) => "{$label} ({$source})",
                array_keys($row['borrowed']), $row['borrowed'],
            ));
        }
        if ($row['computed'] ?? []) {
            $parts[] = 'سعرات محسوبة من البروتين والدهون والكربوهيدرات (4/9/4): '.implode('، ', $row['computed']);
        }

        return $parts ? implode(' | ', $parts) : null;
    }

    private static function formKey(mixed $formId): ?int
    {
        return $formId === null ? null : (int) $formId;
    }

    /**
     * Writes the "per 100g as served" view as the product's official nutrition — same table,
     * same shape as any food's values, just owned by product_id instead of
     * food_source_record_id. Replaces whatever was stored before (a product has exactly one
     * current analysis, never a history of competing ones — see the design discussion).
     *
     * @param  list<string>  $changes  what whoever approves changed in the recipe themselves (RecipeDiff), told to its restaurant
     * @param  bool  $kept  it was approved before that change and stays so (the owner's rule): one
     *                      approved before its allergens were asked for is not taken off for them
     */
    public function approve(Product $product, RecipeAnalysisResult $result, ?User $approvedBy = null, array $changes = [], bool $kept = false): void
    {
        if (! $kept && $product->allergens === null) {
            throw new RecipeNotApprovable('ناقصة: '.self::ALLERGENS.'.');
        }
        if ($result->unconvertedIngredients) {
            throw new RecipeNotApprovable('لا يمكن اعتماد التحليل: مكوّنات لم يمكن تحويلها إلى غرام: '
                .implode('، ', array_unique(array_column($result->unconvertedIngredients, 'label'))).'.');
        }
        if (! $result->canSaveOfficialValue()) {
            throw new RecipeNotApprovable('لا يمكن اعتماد التحليل بلا إدخال الوزن بعد الطبخ.');
        }
        if ($impossible = $result->impossible(self::soldAs($product))) {
            throw new RecipeNotApprovable("لا يمكن اعتماد التحليل. {$impossible}.");
        }
        if ($product->reviewNotes()->open()->exists()) {
            throw new RecipeNotApprovable('على هذا المنتج ملاحظة مفتوحة: ينتظر تعديل صاحب البراند، أو أغلق الملاحظة أولاً.');
        }

        $dataSource = DataSource::where('code', 'internal_product_recipes')->first();
        if (! $dataSource) {
            throw new RecipeNotApprovable('مصدر «وصفات المنتجات» (internal_product_recipes) غير موجود بالقاعدة. بلّغ إدارة المنصة.');
        }

        $rows = collect($result->per100gAfterCooking())
            ->filter(fn (array $row) => $row['amount'] !== null)
            ->map(fn (array $row) => [
                'product_id' => $product->id,
                'nutrient_id' => $row['nutrient']['id'],
                'amount_per_100g' => $row['amount'],
                'unit' => $row['nutrient']['unit'],
                'method' => NutrientValueMethod::Calculated->value,
                'confidence_level' => ConfidenceLevel::Calculated->value,
                'notes' => self::provenanceNote($row),
                'created_at' => now(),
                'updated_at' => now(),
            ])
            ->values()
            ->all();

        if (! $rows) {
            throw new RecipeNotApprovable('لا توجد قيم قابلة للاعتماد (كل النتائج فارغة).');
        }

        $snapshot = $this->snapshots->one($product);
        DB::transaction(function () use ($product, $rows, $approvedBy, $result, $snapshot) {
            FoodNutrientValue::where('product_id', $product->id)->delete();
            FoodNutrientValue::insert($rows);
            // Who made these the official values, and when.
            // Set here only, never through a form (not in $fillable).
            $product->recipe?->forceFill([
                'nutrition_approved_by' => $approvedBy?->getKey(),
                'nutrition_approved_at' => now(),
                // What each ingredient brings, kept with the values it explains (step 4, 1a).
                'contributions' => $result->contributions(),
                // And the recipe itself, to say what changed when it comes back (RecipeDiff).
                'approved_recipe' => $snapshot,
            ])->save();
        });

        app(ProductNotices::class)->approved($product, $changes, $approvedBy, $kept);
    }

    private static function soldAs(Product $product): ServingUnit
    {
        $unit = $product->loadMissing('recipe')->recipe?->serving_unit;

        return $unit instanceof ServingUnit ? $unit : ServingUnit::Plate;
    }
}
