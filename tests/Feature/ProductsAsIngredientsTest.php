<?php

namespace Tests\Feature;

use App\Auth\Access;
use App\Enums\NutritionApprovalStatus as Status;
use App\Enums\ServingUnit;
use App\Filament\Clusters\Brands\Resources\Brands\Pages\EditBrand;
use App\Filament\Clusters\Brands\Resources\Preparations\Pages\CreatePreparation;
use App\Filament\Clusters\Brands\Resources\Preparations\Pages\EditPreparation;
use App\Filament\Clusters\Brands\Resources\Products\Pages\CreateProduct;
use App\Filament\Clusters\Brands\Resources\Products\Pages\EditProduct;
use App\Filament\Clusters\Brands\Resources\Products\Pages\ListProducts;
use App\Filament\Clusters\Brands\Resources\Products\ProductResource;
use App\Filament\Clusters\Brands\Resources\Products\Schemas\IngredientRows;
use App\Filament\Clusters\Kitchen\Resources\Dishes\Pages\EditKitchenDish;
use App\Filament\Resources\PreparationReviews\Pages\EditPreparationReview;
use App\Filament\Resources\RecipeReviews\Pages\EditRecipeReview;
use App\Filament\Resources\RecipeReviews\Pages\ListRecipeReviews;
use App\Filament\Resources\RecipeReviews\RecipeReviewResource;
use App\Models\Brand;
use App\Models\DataSource;
use App\Models\Food;
use App\Models\FoodNutrientValue;
use App\Models\FoodSourceRecord;
use App\Models\MeasureUnit;
use App\Models\Preparation;
use App\Models\PreparationIngredient;
use App\Models\Product;
use App\Models\ProductRecipe;
use App\Models\ProductRecipeIngredient;
use App\Models\User;
use App\Services\Brands\BrandNutritionist;
use App\Services\Nutrition\MadeGraph;
use App\Services\Nutrition\RecipeAnalysisService;
use App\Services\Nutrition\RecipeBreakdown;
use App\Services\Nutrition\RecipePreview;
use App\Services\Nutrition\RecipeSnapshots;
use App\Services\Site\MealCatalog;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Concerns\MealFixtures;
use Tests\TestCase;

/**
 * A product made of the restaurant's other products (the owner's decisions 1a 2a 3a): بارفيه has the
 * granola it sells. Counted from the granola's own recipe, never inside itself, never another
 * restaurant's, and moving every meal it ends up in. A preparation is made of foods only; one saved
 * with a product before that (صوص الكرانولا) goes on counting it.
 */
class ProductsAsIngredientsTest extends TestCase
{
    use MealFixtures;
    use RefreshDatabase;

    private FoodSourceRecord $dates;

    private FoodSourceRecord $milk;

    private User $owner;

    private User $rand;

    /** كرانولا: 300 g of dates and 200 g of milk that weigh 400 g once baked: 240 kcal per 100 g. */
    private Product $granola;

    /** بارفيه: 100 g of the granola and 100 g of milk, in 2 of 100 g: 150 kcal each. */
    private Product $parfait;

    /** صوص الكرانولا, from when products were offered there: 100 g of the granola and 100 g of milk: 150 kcal per 100 g. */
    private Preparation $sauce;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->setUpMeals();
        DataSource::create(['code' => 'internal_product_recipes', 'name' => 'recipes', 'type' => 'recipe', 'priority' => 0]);
        [$this->dates, $this->milk] = [$this->ingredient('تمر'), $this->ingredient('حليب')];
        // Made-up test values per 100 g.
        foreach ([[$this->lentils, 100, 10, 1, 20], [$this->dates, 280, 2, 0, 75], [$this->milk, 60, 3, 3, 5]] as [$record, $kcal, $protein, $fat, $carbs]) {
            foreach (['energy_kcal' => $kcal, 'protein_g' => $protein, 'fat_g' => $fat, 'carbohydrate_g' => $carbs] as $code => $amount) {
                FoodNutrientValue::create(['food_source_record_id' => $record->id, 'nutrient_id' => $this->nutrients[$code]->id,
                    'amount_per_100g' => $amount, 'unit' => $this->nutrients[$code]->unit]);
            }
        }
        $this->owner = $this->user(Access::BRAND_OWNER, 'أبو عبدو');
        $this->brand->managers()->attach($this->owner->id);
        $this->rand = $this->user(Access::NUTRITIONIST, 'رند');
        app(BrandNutritionist::class)->assign($this->brand->fresh(), $this->rand->id);

        $this->granola = $this->product('كرانولا', [[$this->dates, 300], [$this->milk, 200]], 400);
        $this->parfait = $this->product('بارفيه', [[$this->granola, 100], [$this->milk, 100]], 200);
        $this->sauce = $this->preparation('صوص الكرانولا', [[$this->granola, 100], [$this->milk, 100]]);
        $this->app->terminate();
        DB::table('notifications')->delete();
    }

    private function user(string $role, string $name): User
    {
        $user = User::forceCreate(['name' => $name, 'email' => uniqid().'@example.com', 'password' => 'x-secret-1', 'is_active' => true, 'email_verified_at' => now()]);
        $user->assignRole($role);

        return $user;
    }

    /** @param  list<array{0: FoodSourceRecord|Preparation|Product, 1: float}>  $lines */
    private function product(string $name, array $lines, ?float $weight, ?Brand $brand = null): Product
    {
        $this->travel(5)->seconds();
        $product = Product::create(['brand_id' => ($brand ?? $this->brand)->id, 'name' => $name, 'allergens' => []]);
        $recipe = ProductRecipe::create(['product_id' => $product->id, 'servings' => 2, 'weight_after_cooking_g' => $weight]);
        foreach ($lines as $i => [$what, $grams]) {
            ProductRecipeIngredient::create(['product_recipe_id' => $recipe->id, 'measure_unit_id' => $this->grams->id, 'amount' => $grams, 'sort_order' => $i + 1,
                ...match (true) {
                    $what instanceof Preparation => ['preparation_id' => $what->id],
                    $what instanceof Product => ['ingredient_product_id' => $what->id],
                    default => ['food_source_record_id' => $what->id],
                }]);
        }

        return $product;
    }

    /** @param  list<array{0: FoodSourceRecord|Product, 1: float}>  $lines */
    private function preparation(string $name, array $lines, ?Brand $brand = null): Preparation
    {
        $preparation = Preparation::create(['brand_id' => ($brand ?? $this->brand)->id, 'name' => $name]);
        foreach ($lines as $i => [$what, $grams]) {
            PreparationIngredient::create(['preparation_id' => $preparation->id, 'measure_unit_id' => $this->grams->id, 'amount' => $grams, 'sort_order' => $i + 1,
                ...($what instanceof Product ? ['product_id' => $what->id] : ['food_source_record_id' => $what->id])]);
        }

        return $preparation;
    }

    /** كاسة: 100 g of lentils and 100 g of the sauce, in 2 of 100 g: 125 kcal each. */
    private function cup(string $name = 'كاسة'): Product
    {
        return $this->product($name, [[$this->lentils, 100], [$this->sauce, 100]], 200);
    }

    private function approved(Product $product): Product
    {
        $this->travel(5)->seconds();
        $service = app(RecipeAnalysisService::class);
        $service->approve($product->fresh(), $service->analyze($product->fresh()), $this->rand);
        $this->travel(5)->seconds();
        $this->app->terminate();
        DB::table('notifications')->delete();

        return $product;
    }

    private function enter(User $user): void
    {
        $this->app->terminate();
        $this->actingAs(User::findOrFail($user->id));
        Filament::setCurrentPanel('admin');
    }

    private function standing(Product $product): Status
    {
        return Status::of(Status::withApprovalData(Product::query())->findOrFail($product->id));
    }

    private function officialKcal(Product $product): float
    {
        return (float) FoodNutrientValue::query()->where('product_id', $product->id)->where('nutrient_id', $this->nutrients['energy_kcal']->id)->value('amount_per_100g');
    }

    /** @return Collection<int, array{title: string, body: string}> */
    private function bell(User $user): Collection
    {
        $this->app->terminate();

        return $user->notifications()->reorder()->orderBy('created_at')->get()
            ->map(fn ($notice) => ['title' => (string) $notice->getAttribute('data')['title'], 'body' => (string) $notice->getAttribute('data')['body']])->values();
    }

    /** @return array<string, mixed> a row as the page holds it */
    private function typed(string|int $value, float $grams): array
    {
        return ['food_source_record_id' => $value, 'amount' => $grams, 'measure_unit_id' => $this->grams->id, 'food_portion_id' => null];
    }

    /** The state path of the row of dates in the granola's recipe. */
    private function datesRow(): string
    {
        $row = ProductRecipeIngredient::query()->where('product_recipe_id', $this->granola->recipe->id)->where('food_source_record_id', $this->dates->id)->sole();

        return "data.recipe.ingredients.record-{$row->id}.amount";
    }

    private function kcalPerSale(Product $product): float
    {
        return (float) app(RecipeAnalysisService::class)->analyze($product->fresh())->perServing()[$this->nutrients['energy_kcal']->id]['amount'];
    }

    /** The ingredient field of the page's first row. */
    private function firstField(Testable $page): Select
    {
        $path = $page->get('data.recipe') !== null ? 'recipe.ingredients' : 'ingredients';
        $row = array_key_first((array) $page->get("data.{$path}"));
        $field = $page->instance()->getSchema('form')->getComponent("{$path}.{$row}.food_source_record_id");
        assert($field instanceof Select);

        return $field;
    }

    /** What the page shows, and what the ingredient field of its first row offers and finds. */
    private function sent(Testable $page): string
    {
        $field = $this->firstField($page);

        return implode("\n", [$page->html(), ...$field->getOptions(), ...$field->getSearchResults('كرانولا'), ...$field->getSearchResults('معمول'), ...$field->getSearchResults('خلطة')]);
    }

    private function assertOffers(Testable $page, string ...$texts): void
    {
        foreach ($texts as $text) {
            $this->assertTrue(str_contains($this->sent($page), $text), "The page does not have «{$text}».");
        }
    }

    private function assertNowhere(Testable $page, string ...$texts): void
    {
        foreach ($texts as $text) {
            $this->assertFalse(str_contains($this->sent($page), $text), "The page has «{$text}».");
        }
    }

    // ---- the numbers

    /** By hand: the granola is 960 kcal in 400 g, so 240 per 100 g; the parfait 240 + 60 for 2. */
    public function test_it_is_counted_from_its_own_recipe_at_its_cooked_weight(): void
    {
        $this->assertEqualsWithDelta(150, $this->kcalPerSale($this->parfait), 0.0001);
        // And through a preparation that has it: the sauce 240 + 60 in 200 g; the recipe 100 + 150 for 2.
        $this->assertEqualsWithDelta(125, $this->kcalPerSale($this->cup()), 0.0001);

        // The same as it is typed, before any save.
        $typed = app(RecipePreview::class)->of(['servings' => 2, 'weight_after_cooking_g' => 200,
            'ingredients' => [$this->typed("m{$this->granola->id}", 100), $this->typed($this->milk->id, 100)]], $this->brand->id);
        $this->assertEqualsWithDelta(150, $typed->amount('energy_kcal'), 0.0001);
        $this->assertSame([], $typed->missing);
    }

    /** Each level at its own weight: the box holds 60 g of the parfait's 300 kcal in 200 g. */
    public function test_it_goes_as_deep_as_it_was_written(): void
    {
        $this->assertEqualsWithDelta((90 + 100) / 2, $this->kcalPerSale($this->product('علبة', [[$this->parfait, 60], [$this->lentils, 100]], 160)), 0.0001);

        // A preparation of a product of a preparation: كاسة is 250 kcal in 200 g; 80 g of it hold 100, and the milk 12.
        $mix = $this->preparation('خلطة', [[$this->cup(), 80], [$this->milk, 20]]);
        $this->assertEqualsWithDelta((112 + 100) / 2, $this->kcalPerSale($this->product('طبق', [[$mix, 100], [$this->lentils, 100]], 200)), 0.0001);
    }

    public function test_the_table_opens_it_on_its_own_rows_as_they_were_written(): void
    {
        $cream = $this->preparation('كريمة تمر', [[$this->dates, 50], [$this->milk, 50]]);
        // 100 g of the cream (170) and 100 g of the granola (240) in 200 g; half of it is 205 kcal.
        $box = $this->product('علبة', [[$this->product('خلطة', [[$cream, 100], [$this->granola, 100]], 200), 100], [$this->milk, 100]], 200);
        $rows = RecipeBreakdown::of(app(RecipeAnalysisService::class)->analyze($box->fresh()))->rows;

        $this->assertSame([['خلطة', true, false], ['حليب', false, false]], array_map(fn ($row) => [$row->name, $row->product, $row->preparation], $rows));
        $this->assertSame([['كريمة تمر', false, true], ['كرانولا', true, false]], array_map(fn ($row) => [$row->name, $row->product, $row->preparation], $rows[0]->foods));
        $this->assertEqualsWithDelta(205 / 2, $rows[0]->amounts['energy_kcal'], 0.0001);
        $this->assertEqualsWithDelta([42.5, 60], array_map(fn ($row) => $row->amounts['energy_kcal'], $rows[0]->foods), 0.0001);

        $this->enter($this->owner);
        Livewire::test(EditProduct::class, ['record' => $box->id])->assertSeeInOrder(['خلطة', 'منتج', 'كريمة تمر', 'تحضير خاص', 'كرانولا', 'منتج']);
    }

    public function test_a_product_with_an_unfinished_recipe_is_offered_and_never_counted_as_zero(): void
    {
        $this->granola->recipe->update(['weight_after_cooking_g' => null]);
        $result = app(RecipeAnalysisService::class)->analyze($this->parfait->fresh());

        $this->assertFalse($result->canSaveOfficialValue());
        $this->assertStringContainsString('وصفة «كرانولا» ناقصة: وزن الطبخة بعد الطبخ', $result->unconvertedIngredients[0]['problem']);

        // Its owner reads why on the row and in the table, and the product still saves.
        $this->enter($this->owner);
        $page = Livewire::test(EditProduct::class, ['record' => $this->parfait->id]);
        $this->assertOffers($page, 'كرانولا · منتجي');
        $page->assertSee('⚠ وصفته ناقصة')->assertSee('وصفة «كرانولا» ناقصة: وزن الطبخة بعد الطبخ')->call('save')->assertHasNoFormErrors();

        // An approver cannot sign the meal either.
        $this->enter($this->rand);
        Livewire::test(EditRecipeReview::class, ['record' => $this->parfait->id])->call('saveAndApprove');
        $this->assertNotSame(Status::Approved, $this->standing($this->parfait));
    }

    public function test_only_grams_or_kilos(): void
    {
        $cup = MeasureUnit::create(['code' => 'cup', 'name_ar' => 'كوب', 'dimension' => 'household']);
        $row = ['measure_unit_id' => $cup->id] + $this->typed("m{$this->granola->id}", 1);

        $this->enter($this->owner);
        $page = Livewire::test(CreateProduct::class)->fillForm(['name' => 'علبة', 'recipe.ingredients' => [$row]])->assertDontSee('= 1 غ');
        $page->assertSee('⚠')->assertSee('اكتب كمية «كرانولا» بالغرام أو الكيلو.');
    }

    public function test_an_impossible_product_inside_is_the_one_named(): void
    {
        // 253 g of macros in 200 g of granola; the milk beside it would hide it in the parfait.
        $this->granola->recipe->update(['weight_after_cooking_g' => 200]);

        $result = app(RecipeAnalysisService::class)->analyze($this->parfait->fresh());
        $this->assertStringContainsString('كل 100 غ من «كرانولا»', (string) $result->impossible(ServingUnit::Plate));
        $this->enter($this->rand);
        Livewire::test(EditRecipeReview::class, ['record' => $this->parfait->id])->assertSee('افتحه من «منتجات جوّاه»')->call('saveAndApprove');
        $this->assertSame(Status::Awaiting, $this->standing($this->parfait));

        $this->enter($this->owner);
        Livewire::test(EditProduct::class, ['record' => $this->parfait->id])->assertSee((string) $result->impossibleMade())->assertSee('صلّحه من «منتجات جوّاه»');
        Livewire::test(EditPreparation::class, ['record' => $this->sauce->id])->assertSee((string) $result->impossibleMade());
    }

    // ---- the form

    public function test_the_owner_picks_a_product_and_it_is_kept_as_one(): void
    {
        $this->enter($this->owner);
        $page = Livewire::test(CreateProduct::class);
        $this->assertOffers($page, 'كرانولا · منتجي', 'بارفيه · منتجي', 'صوص الكرانولا · تحضيري');
        $page->fillForm(['name' => 'علبة', 'recipe.weight_after_cooking_g' => 60, 'recipe.ingredients' => [
            $this->typed("m{$this->granola->id}", 50), $this->typed("p{$this->sauce->id}", 5), $this->typed($this->milk->id, 10)]])
            ->assertSee('= 50 غ')
            ->call('create')->assertHasNoFormErrors();

        $rows = Product::query()->where('name', 'علبة')->sole()->recipe->ingredients;
        $this->assertSame([$this->granola->id, null, null], $rows->pluck('ingredient_product_id')->all());
        $this->assertSame([null, $this->sauce->id, null], $rows->pluck('preparation_id')->all());
        $this->assertSame([null, null, $this->milk->id], $rows->pluck('food_source_record_id')->all());

        // Opened again it is still the product; changed to a preparation, then to a food, the column empties.
        $box = Product::query()->where('name', 'علبة')->sole();
        $path = "data.recipe.ingredients.record-{$rows[0]->id}.food_source_record_id";
        $kept = fn (): array => array_values($rows[0]->fresh()->only(['ingredient_product_id', 'preparation_id', 'food_source_record_id']));
        Livewire::test(EditProduct::class, ['record' => $box->id])->assertSet($path, "m{$this->granola->id}")
            ->set($path, "p{$this->sauce->id}")->call('save')->assertHasNoFormErrors();
        $this->assertSame([null, $this->sauce->id, null], $kept());
        Livewire::test(EditProduct::class, ['record' => $box->id])->set($path, $this->dates->id)->call('save')->assertHasNoFormErrors();
        $this->assertSame([null, null, $this->dates->id], $kept());
    }

    public function test_an_empty_row_is_left_out_and_a_started_one_asks_for_the_rest(): void
    {
        $this->enter($this->owner);
        $empty = ['food_source_record_id' => null, 'amount' => null, 'measure_unit_id' => null, 'food_portion_id' => null];
        Livewire::test(CreateProduct::class)
            ->fillForm(['name' => 'علبة', 'recipe.ingredients' => ['a' => $this->typed("m{$this->granola->id}", 50), 'b' => $empty]])
            ->call('create')->assertHasNoFormErrors();
        $this->assertSame([$this->granola->id], Product::query()->where('name', 'علبة')->sole()->recipe->ingredients->pluck('ingredient_product_id')->all());

        Livewire::test(CreateProduct::class)
            ->fillForm(['name' => 'كيس', 'recipe.ingredients' => ['a' => ['food_source_record_id' => "m{$this->granola->id}"] + $empty]])
            ->call('create')->assertHasFormErrors(['recipe.ingredients.a.amount', 'recipe.ingredients.a.measure_unit_id']);
    }

    /** The owner's request: the products are not in the preparations' list any more. */
    public function test_a_preparation_offers_foods_only_and_keeps_a_product_it_already_has(): void
    {
        $this->enter($this->owner);
        $page = Livewire::test(CreatePreparation::class);
        $this->assertOffers($page, 'تمر', 'حليب');
        $this->assertNowhere($page, 'منتجي', 'تحضيري', 'بارفيه');
        $page->fillForm(['name' => 'حشوة', 'ingredients' => ['new' => $this->typed("m{$this->granola->id}", 50)]])
            ->call('create')->assertHasFormErrors(['ingredients.new.food_source_record_id']);
        $this->assertDatabaseMissing('preparations', ['name' => 'حشوة']);

        // One saved with it still reads it by its name, counts it, and saves.
        $page = Livewire::test(EditPreparation::class, ['record' => $this->sauce->id])->assertSee('300.00');
        $this->assertSame('كرانولا (منتج)', $this->firstField($page)->getOptionLabel());
        $this->assertNowhere($page, 'منتجي', 'بارفيه');
        $rows = $page->get('data.ingredients');
        $page->fillForm(['name' => 'صوص'])->call('save')->assertHasNoFormErrors();
        $this->assertSame([$this->granola->id, null], $this->sauce->ingredients()->pluck('product_id')->all());

        // But takes no other, and once it is taken off it does not come back.
        $page->set('data.ingredients', $rows + ['new' => $this->typed("m{$this->parfait->id}", 10)])->call('save')->assertHasFormErrors(['ingredients.new.food_source_record_id']);
        $path = 'data.ingredients.'.array_key_first($rows).'.food_source_record_id';
        Livewire::test(EditPreparation::class, ['record' => $this->sauce->id])->set($path, $this->dates->id)->call('save')->assertHasNoFormErrors();
        Livewire::test(EditPreparation::class, ['record' => $this->sauce->id])->set($path, "m{$this->granola->id}")->call('save')->assertHasFormErrors();
        $this->assertSame([null, null], $this->sauce->ingredients()->pluck('product_id')->all());

        $this->enter($this->rand);
        $this->assertNowhere(Livewire::test(EditPreparationReview::class, ['record' => $this->sauce->id]), '(منتج)', '(تحضير خاص)');
    }

    /** The platform's own kitchen has neither (decision 4a: restaurants and brands only). */
    public function test_a_kitchen_dish_is_made_of_foods_only(): void
    {
        $platform = Brand::platform();
        [$dish, $other] = [$this->product('مجدرة', [[$this->lentils, 100]], 100, $platform), $this->product('فتة', [[$this->lentils, 100]], 100, $platform)];
        $this->signInAs(Access::SUPER_ADMIN);
        Filament::setCurrentPanel('admin');

        $page = Livewire::test(EditKitchenDish::class, ['record' => $dish->id]);
        $this->assertNowhere($page, 'فتة', 'منتجي', '(منتج)');
        $page->set('data.recipe.ingredients.new', $this->typed("m{$other->id}", 10))->call('save')->assertHasFormErrors(['recipe.ingredients.new.food_source_record_id']);

        // Nor through a role that approves everywhere and keeps the kitchen too.
        $both = $this->user(Access::REVIEWER, 'مراجع');
        $both->givePermissionTo(Access::KITCHEN_MANAGE);
        $this->enter($both);
        $this->assertNowhere(Livewire::test(EditKitchenDish::class, ['record' => $dish->id]), 'فتة', '(منتج)');
    }

    public function test_whoever_approves_reads_and_writes_it_by_its_name(): void
    {
        $this->enter($this->rand);
        $page = Livewire::test(EditRecipeReview::class, ['record' => $this->parfait->id]);
        $this->assertOffers($page, 'كرانولا (منتج)', 'صوص الكرانولا (تحضير خاص)');
        $this->assertNowhere($page, 'منتجي', 'تحضيري');
        $page->set('data.recipe.ingredients.new', $this->typed("m{$this->product('تمرية', [[$this->dates, 100]], 100)->id}", 10));
        $page->call('save')->assertHasNoFormErrors();
        $this->assertSame(2, $this->parfait->recipe->ingredients()->whereNotNull('ingredient_product_id')->count());

        // Found in the approvals table by what is in it.
        Livewire::test(ListRecipeReviews::class)->searchTable('كرانولا')->assertCanSeeTableRecords([$this->granola, $this->parfait]);
        Livewire::test(ListRecipeReviews::class)->searchTable('تمرية')->assertCanSeeTableRecords([$this->parfait])->assertCanNotSeeTableRecords([$this->granola]);
    }

    public function test_the_tab_of_its_own_leads_to_each_to_correct_it(): void
    {
        $this->enter($this->owner);
        Livewire::test(EditProduct::class, ['record' => $this->parfait->id])->assertSee('منتجات جوّاه')
            ->assertSee('تمر 300 غ، حليب 200 غ. بعد الطبخ 400 غ')
            ->assertSeeHtml(e(ProductResource::getUrl('edit', ['record' => $this->granola->id])));
        $this->assertStringContainsString('التحضيرات', Livewire::test(EditProduct::class, ['record' => $this->cup()->id])->html());
        $both = $this->product('علبة', [[$this->granola, 10], [$this->sauce, 10]], 20);
        $page = Livewire::test(EditProduct::class, ['record' => $both->id])->assertSee('تحضيرات ومنتجات');
        $this->assertSame(["p{$this->sauce->id}", "m{$this->granola->id}"], array_keys($page->instance()->made()));

        $this->enter($this->rand);
        $page = Livewire::test(EditRecipeReview::class, ['record' => $this->parfait->id]);
        $this->assertSame(RecipeReviewResource::getUrl('edit', ['record' => $this->granola->id]), $page->instance()->madeUrl("m{$this->granola->id}"));
        // Nothing to correct on one with no foods: it is not in the approvals at all.
        $this->granola->recipe->ingredients()->delete();
        $this->assertNull(Livewire::test(EditRecipeReview::class, ['record' => $this->parfait->id])->assertOk()->instance()->madeUrl("m{$this->granola->id}"));
    }

    // ---- never inside itself

    public function test_what_would_be_inside_itself_is_neither_offered_nor_accepted(): void
    {
        $cup = $this->cup();
        $box = $this->product('علبة', [[$this->parfait, 60]], 60);
        $this->preparation('كريمة', [[$this->milk, 100]]);
        $free = $this->product('شوربة', [[$this->lentils, 100]], 100);
        $this->enter($this->owner);

        // The granola is in the parfait and in the sauce, so in what has those too.
        $page = Livewire::test(EditProduct::class, ['record' => $this->granola->id]);
        $this->assertOffers($page, 'كريمة · تحضيري', 'شوربة · منتجي');
        $this->assertNowhere($page, 'كرانولا · منتجي', 'بارفيه', 'علبة · منتجي', 'كاسة · منتجي', 'صوص الكرانولا');
        $rows = $page->get('data.recipe.ingredients');
        foreach (["m{$this->granola->id}", "m{$this->parfait->id}", "m{$box->id}", "m{$cup->id}", "p{$this->sauce->id}"] as $key) {
            $page->set('data.recipe.ingredients', $rows + ['new' => $this->typed($key, 10)])->call('save')
                ->assertHasFormErrors(['recipe.ingredients.new.food_source_record_id']);
        }
        $this->assertSame(2, $this->granola->recipe->ingredients()->count());

        // The other way round is fine.
        $this->assertOffers(Livewire::test(EditProduct::class, ['record' => $free->id]), 'كرانولا · منتجي', 'بارفيه · منتجي', 'صوص الكرانولا · تحضيري');
    }

    /** Two people could still close a loop at the same moment: it says so, and nothing spins. */
    public function test_a_loop_in_the_data_is_told_and_never_endless(): void
    {
        ProductRecipeIngredient::create(['product_recipe_id' => $this->granola->recipe->id, 'ingredient_product_id' => $this->parfait->id,
            'measure_unit_id' => $this->grams->id, 'amount' => 10, 'sort_order' => 3]);
        ProductRecipeIngredient::create(['product_recipe_id' => $this->granola->recipe->id, 'preparation_id' => $this->sauce->id,
            'measure_unit_id' => $this->grams->id, 'amount' => 10, 'sort_order' => 4]);

        foreach ([$this->granola, $this->parfait] as $product) {
            $result = app(RecipeAnalysisService::class)->analyze($product->fresh());
            $this->assertFalse($result->canSaveOfficialValue());
            $this->assertStringContainsString('صار جوّا حاله', $result->unconvertedIngredients[0]['problem']);
            $this->assertNotNull(app(RecipeSnapshots::class)->one($product));
        }
        $this->assertSame([$this->parfait->id], app(MadeGraph::class)->uses([$this->sauce->id], [$this->granola->id])['products']);

        $this->enter($this->owner);
        Livewire::test(EditPreparation::class, ['record' => $this->sauce->id])->assertSee('صار جوّا حاله');
        Livewire::test(EditProduct::class, ['record' => $this->granola->id])->assertOk()->assertSee('صار جوّا حاله');
        // Taken out of one of them, it is whole again.
        $this->granola->recipe->ingredients()->whereNull('food_source_record_id')->get()->each->delete();
        $this->assertEqualsWithDelta(150, $this->kcalPerSale($this->parfait), 0.0001);
    }

    // ---- never another restaurant's

    public function test_another_restaurants_product_is_not_offered_not_accepted_and_not_named(): void
    {
        $else = Brand::create(['name' => 'غيره']);
        $secret = $this->product('خلطة سرّية', [[$this->dates, 100]], 100, $else);

        $this->enter($this->owner);
        $page = Livewire::test(CreateProduct::class)->fillForm(['name' => 'علبة', 'recipe.weight_after_cooking_g' => 100, 'recipe.ingredients' => ['new' => $this->typed("m{$secret->id}", 100)]]);
        // Not in the live numbers before the save either: 280 kcal would tell its recipe.
        $this->assertStringNotContainsString('280', (string) preg_replace('/\s+/u', ' ', strip_tags($page->html())));
        $this->assertNowhere($page, 'خلطة سرّية');
        $page->call('create')->assertHasFormErrors(['recipe.ingredients.new.food_source_record_id']);
        $this->assertNowhere($page, 'خلطة سرّية');
        $this->assertDatabaseMissing('products', ['name' => 'علبة']);

        // Naming the other brand on the page opens nothing of it.
        $this->assertSame([], IngredientRows::ownOptions($this->pageOf($else->id)));
        $this->assertNull(IngredientRows::ownBrand($this->pageOf($else->id)));

        // Even a row forced into the database says nothing of what it is.
        $this->parfait->recipe->ingredients()->whereNotNull('ingredient_product_id')->update(['ingredient_product_id' => $secret->id]);
        PreparationIngredient::query()->where('preparation_id', $this->sauce->id)->whereNotNull('product_id')->update(['product_id' => $secret->id]);
        $this->assertNowhere(Livewire::test(EditProduct::class, ['record' => $this->parfait->id]), 'خلطة سرّية', '280.00');
        $this->assertNowhere(Livewire::test(EditPreparation::class, ['record' => $this->sauce->id]), 'خلطة سرّية', '280.00');
        foreach ([$this->parfait, $this->cup()] as $product) {
            $result = app(RecipeAnalysisService::class)->analyze($product->fresh());
            $this->assertFalse($result->canSaveOfficialValue());
            $this->assertStringNotContainsString('خلطة سرّية', (string) json_encode($result->unconvertedIngredients, JSON_UNESCAPED_UNICODE));
            $this->assertStringNotContainsString('خلطة سرّية', (string) json_encode(app(RecipeSnapshots::class)->one($product), JSON_UNESCAPED_UNICODE));
        }

        // Nor to the nutritionist of this restaurant only.
        $this->enter($this->rand);
        $this->assertNowhere(Livewire::test(EditRecipeReview::class, ['record' => $this->parfait->id]), 'خلطة سرّية', '280.00');
        $this->assertNowhere(Livewire::test(EditPreparationReview::class, ['record' => $this->sauce->id]), 'خلطة سرّية');
    }

    private function pageOf(int $brandId): object
    {
        return new class($brandId)
        {
            /** @var array<string, int> */
            public array $data;

            public function __construct(int $brandId)
            {
                $this->data = ['brand_id' => $brandId];
            }
        };
    }

    public function test_an_owner_of_two_never_mixes_them(): void
    {
        $second = Brand::create(['name' => 'الفرع التاني']);
        $second->managers()->attach($this->owner->id);
        $theirs = $this->product('معمول', [[$this->dates, 100]], 100, $second);

        $this->enter($this->owner);
        $page = Livewire::test(EditProduct::class, ['record' => $this->parfait->id]);
        $this->assertNowhere($page, 'معمول');
        $page->set('data.recipe.ingredients.new', $this->typed("m{$theirs->id}", 10))->call('save')
            ->assertHasFormErrors(['recipe.ingredients.new.food_source_record_id']);

        // On a new one the list follows the restaurant picked.
        $page = Livewire::test(CreateProduct::class)->fillForm(['brand_id' => $second->id]);
        $this->assertOffers($page, 'معمول · منتجي');
        $this->assertNowhere($page, 'كرانولا · منتجي');
    }

    // ---- approval

    public function test_its_restaurant_reads_which_other_meals_leave_before_saving(): void
    {
        $cup = $this->approved($this->cup());
        $this->approved($this->parfait);
        $this->approved($this->granola);
        $this->enter($this->owner);
        $page = Livewire::test(EditProduct::class, ['record' => $this->granola->id]);
        $this->travel(5)->seconds();
        $page->set($this->datesRow(), 200)->call('save')->assertActionMounted('confirmChange')
            ->assertMountedActionModalSee(['3 وجبات رح ينشالوا من المنيو', 'تمر من 300 غ لـ 200 غ', '«كرانولا» مستعمل بـ: بارفيه، صوص الكرانولا (تحضير)', 'كاسة', 'رند'])->assertNotNotified();

        // Asked, and nothing kept yet.
        $this->assertSame([Status::Approved, Status::Approved, Status::Approved], array_map($this->standing(...), [$this->granola, $this->parfait, $cup]));
        $this->assertCount(0, $this->bell($this->rand));

        $page->callMountedAction()->assertHasNoFormErrors()->assertNotified();
        $this->assertSame([Status::Changed, Status::Changed, Status::Changed], array_map($this->standing(...), [$this->granola, $this->parfait, $cup]));
        $this->assertSame([], app(MealCatalog::class)->meals());
        // One notice for all of it.
        $this->assertStringContainsString('بارفيه', implode(' ', $this->bell($this->rand)->sole()));

        // Whoever approves reads what changed inside it.
        $this->enter($this->rand);
        Livewire::test(EditRecipeReview::class, ['record' => $this->parfait->id])->assertSee('تمر بـ«كرانولا» من 300 غ لـ 200 غ');
    }

    public function test_a_row_added_or_taken_out_reaches_the_meals_made_with_it(): void
    {
        $box = $this->product('علبة', [[$this->parfait, 60], [$this->lentils, 100]], 160);
        $change = [
            fn () => ProductRecipeIngredient::create(['product_recipe_id' => $this->granola->recipe->id, 'food_source_record_id' => $this->lentils->id,
                'measure_unit_id' => $this->grams->id, 'amount' => 10, 'sort_order' => 3]),
            fn () => $this->granola->recipe->ingredients()->where('food_source_record_id', $this->lentils->id)->sole()->delete(),
            fn () => $this->granola->recipe->fresh()->update(['weight_after_cooking_g' => 450]),
        ];
        foreach ($change as $make) {
            $this->approved($this->parfait);
            $this->approved($box);
            $make();
            $this->assertSame([Status::Changed, Status::Changed], [$this->standing($this->parfait), $this->standing($box)]);
        }
    }

    public function test_it_asks_nothing_when_no_other_meal_leaves(): void
    {
        $this->approved($this->parfait);
        $this->approved($this->granola);
        $this->enter($this->owner);

        // Its name and how many it makes change nothing in a gram of it.
        $page = Livewire::test(EditProduct::class, ['record' => $this->granola->id]);
        $this->travel(5)->seconds();
        $page->fillForm(['name' => 'كرانولا بالتمر', 'recipe.servings' => 5])->call('save')->assertActionNotMounted()->assertHasNoFormErrors();
        $this->assertSame(Status::Approved, $this->standing($this->parfait));
        $this->assertSame(Status::Changed, $this->standing($this->granola));

        // The meal it is in is hidden: nothing leaves the menu.
        $this->parfait->update(['is_active' => false]);
        $page = Livewire::test(EditProduct::class, ['record' => $this->granola->id]);
        $this->travel(5)->seconds();
        $page->set($this->datesRow(), 200)->call('save')->assertActionNotMounted()->assertHasNoFormErrors();
        $this->assertSame(Status::Changed, $this->standing($this->parfait));
    }

    public function test_whoever_approves_corrects_it_and_the_meals_with_it_stay_approved(): void
    {
        $cup = $this->approved($this->cup());
        $this->approved($this->parfait);
        $waiting = $this->product('بارفيه كبير', [[$this->granola, 200], [$this->milk, 200]], 400);
        $this->approved($this->granola);
        $this->enter($this->rand);
        $page = Livewire::test(EditRecipeReview::class, ['record' => $this->granola->id]);
        $this->travel(5)->seconds();
        // 200 g of dates: 560 + 120 = 680 kcal in 400 g, 170 per 100 g.
        $page->set($this->datesRow(), 200)->call('save')->assertActionNotMounted()->assertHasNoFormErrors()->assertNotified('انحفظت، وهي معتمدة');

        $this->assertSame([Status::Approved, Status::Approved, Status::Approved, Status::Awaiting], array_map($this->standing(...), [$this->granola, $this->parfait, $cup, $waiting]));
        $this->assertEqualsWithDelta(170, $this->officialKcal($this->granola), 0.001);
        // The parfait and the sauce 170 + 60 in 200 g; the cup 100 + 115 in 200 g.
        $this->assertEqualsWithDelta(115, $this->officialKcal($this->parfait), 0.001);
        $this->assertEqualsWithDelta(107.5, $this->officialKcal($cup), 0.001);

        $notice = $this->bell($this->owner)->sole();
        $this->assertStringContainsString('تمر من 300 غ لـ 200 غ', $notice['body']);
        $this->assertStringContainsString('بارفيه، كاسة', $notice['body']);
        $this->assertStringNotContainsString('بارفيه كبير', $notice['body']);
        $this->assertCount(0, $this->bell($this->rand));
    }

    public function test_a_correction_that_would_spoil_a_meal_with_it_is_not_saved_at_all(): void
    {
        $this->approved($this->parfait);
        $this->enter($this->rand);
        // The granola itself waits: only the parfait would break.
        $page = Livewire::test(EditRecipeReview::class, ['record' => $this->granola->id]);
        $this->travel(5)->seconds();
        $page->fillForm(['recipe.weight_after_cooking_g' => 100])->call('save')->assertNotified('ما انحفظت');

        $this->assertEqualsWithDelta(400, (float) $this->granola->recipe->fresh()->weight_after_cooking_g, 0.001);
        $this->assertSame(Status::Approved, $this->standing($this->parfait));
        $this->assertEqualsWithDelta(150, $this->officialKcal($this->parfait), 0.001);
    }

    public function test_a_preparation_reaches_the_meals_made_with_a_product_that_has_it(): void
    {
        // The sauce is in كاسة, and كاسة in طبق.
        $cup = $this->approved($this->cup());
        $dish = $this->approved($this->product('طبق', [[$cup, 80], [$this->milk, 20], [$this->lentils, 100]], 200));

        $this->enter($this->rand);
        Livewire::withQueryParams(['preparation' => $this->sauce->id])->test(ListRecipeReviews::class)->assertCanSeeTableRecords([$cup, $dish])->assertCanNotSeeTableRecords([$this->granola, $this->parfait]);

        $page = Livewire::test(EditPreparationReview::class, ['record' => $this->sauce->id]);
        $row = PreparationIngredient::query()->where('preparation_id', $this->sauce->id)->where('food_source_record_id', $this->milk->id)->sole();
        $this->travel(5)->seconds();
        // 240 + 180 in 400 g: 105 per 100 g. The cup 205 in 200; the dish (82 + 12 + 100) in 200.
        $page->set("data.ingredients.record-{$row->id}.amount", 300)->call('save')->assertHasNoFormErrors()->assertNotified('انحفظ التحضير');
        $this->assertEqualsWithDelta(102.5, $this->officialKcal($cup), 0.001);
        $this->assertEqualsWithDelta(97, $this->officialKcal($dish), 0.001);
        $this->assertSame([Status::Approved, Status::Approved], [$this->standing($cup), $this->standing($dish)]);
    }

    // ---- held by what is made of it

    public function test_it_is_not_deleted_nor_moved_while_something_is_made_of_it(): void
    {
        $this->enter($this->owner);
        $this->assertSame('«كرانولا» مستعمل بـ: بارفيه، صوص الكرانولا (تحضير). شيله من مكوّناتها أول، بعدين احذفه.', $this->granola->deletionBlocker());
        PreparationIngredient::query()->where('product_id', $this->granola->id)->delete();

        Livewire::test(EditProduct::class, ['record' => $this->granola->id])->callAction(DeleteAction::class);
        $free = $this->product('شوربة', [[$this->lentils, 100]], 100);
        Livewire::test(ListProducts::class)->selectTableRecords([$this->granola->id, $free->id])->callAction(TestAction::make('delete')->table()->bulk());
        $this->assertModelExists($this->granola);

        $second = Brand::create(['name' => 'الفرع التاني']);
        $second->managers()->attach($this->owner->id);
        $this->enter($this->owner);
        Livewire::test(EditProduct::class, ['record' => $this->granola->id])->fillForm(['brand_id' => $second->id])->call('save')->assertHasFormErrors(['brand_id']);
        $this->assertSame($this->brand->id, (int) $this->granola->fresh()->brand_id);

        // The parfait itself goes, and then nothing holds the granola.
        Livewire::test(EditProduct::class, ['record' => $this->parfait->id])->callAction(DeleteAction::class);
        $this->assertModelMissing($this->parfait);
        Livewire::test(EditProduct::class, ['record' => $this->granola->id])->callAction(DeleteAction::class);
        $this->assertModelMissing($this->granola);
    }

    public function test_the_database_refuses_it_as_a_last_guard(): void
    {
        PreparationIngredient::query()->where('product_id', $this->granola->id)->delete();
        $this->expectException(QueryException::class);
        $this->granola->delete();
    }

    public function test_a_client_is_still_deleted_with_all_of_it(): void
    {
        $this->cup();
        $this->product('علبة', [[$this->parfait, 60], [$this->granola, 10]], 70);
        $this->signInAs(Access::SUPER_ADMIN);
        Livewire::test(EditBrand::class, ['record' => $this->brand->id])->callAction(DeleteAction::class);

        $this->assertModelMissing($this->brand);
        foreach (['products', 'preparations', 'preparation_ingredients', 'product_recipe_ingredients'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    // ---- allergens and the site

    public function test_what_the_product_was_said_to_hold_is_told_beside_the_choice(): void
    {
        $this->granola->update(['allergens' => ['gluten', 'tree_nuts']]);
        $cup = $this->cup();
        $this->enter($this->owner);
        foreach ([$this->parfait, $cup] as $meal) {
            $page = Livewire::test(EditProduct::class, ['record' => $meal->id]);
            $this->assertSame(['كرانولا' => ['holds' => ['الغلوتين', 'المكسرات'], 'left' => true]], $page->instance()->allergensInside());
            $page->assertSee('الغلوتين، المكسرات')->assertSee('تأكد إنك اخترتها فوق');

            // Told, never put in the answer (decision 3a), and quiet once it is there.
            $page->call('save')->assertHasNoFormErrors();
            $this->assertSame([], $meal->fresh()->allergens);
            $page->set('data.allergens', ['gluten', 'tree_nuts'])->assertDontSee('تأكد إنك اخترتها فوق');
        }

        $this->granola->update(['allergens' => null]);
        Livewire::test(EditProduct::class, ['record' => $this->parfait->id])->assertSee('لسا ما انحدّدت مسبّباتها');
        $this->granola->update(['allergens' => []]);
        $this->assertSame([], Livewire::test(EditProduct::class, ['record' => $this->parfait->id])->instance()->allergensInside());
    }

    public function test_the_site_names_it_and_not_what_is_in_it_and_marks_what_is_estimated(): void
    {
        $cup = $this->approved($this->cup());
        $this->approved($this->parfait);
        $on = fn (Product $product) => collect(app(MealCatalog::class)->meals())->firstWhere('id', $product->id);
        $this->assertSame(['كرانولا', 'حليب'], $on($this->parfait)->ingredients);
        $this->assertContains('صوص الكرانولا', $on($cup)->ingredients);
        $this->assertNotContains('كرانولا', $on($cup)->ingredients);
        $this->assertSame(['calculated', 'calculated'], [$on($this->parfait)->verification, $on($cup)->verification]);
        $this->get(route('site.meals.show', $this->parfait->id))->assertOk()->assertSee('كرانولا')->assertDontSee('تمر');

        // A new name shows at once, in «من أين؟» too, and takes nothing off the site.
        $this->granola->update(['name' => 'كرانولا بالجوز']);
        $this->assertSame(['كرانولا بالجوز', 'حليب'], $on($this->parfait)->ingredients);
        $this->assertContains('كرانولا بالجوز', array_column($on($this->parfait)->contributions['energy_kcal'], 'label'));
        $this->assertNotContains('كرانولا', array_column($on($this->parfait)->contributions['energy_kcal'], 'label'));

        // A stand-in food levels down still makes the meals an estimate.
        $this->dates->update(['notes' => 'مقاربة: تمر | FDC: 1']);
        $this->assertSame(['estimated', 'estimated'], [$on($this->parfait)->verification, $on($cup)->verification]);
    }

    // ---- queries

    public function test_the_pages_cost_the_same_however_many_products_are_used(): void
    {
        $cost = function (string $page, array $with = []): int {
            $this->app->forgetScopedInstances();
            Cache::flush();
            DB::flushQueryLog();
            DB::enableQueryLog();
            Livewire::test($page, $with)->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $pages = [
            [$this->owner, EditProduct::class, ['record' => $this->parfait->id]],
            [$this->owner, EditPreparation::class, ['record' => $this->sauce->id]],
            [$this->rand, EditRecipeReview::class, ['record' => $this->parfait->id]],
            [$this->rand, ListRecipeReviews::class, []],
        ];
        $all = function () use ($pages, $cost): array {
            $out = [];
            foreach ($pages as [$who, $page, $with]) {
                $this->enter($who);
                $cost($page, $with);
                $out[$page] = $cost($page, $with);
            }

            return $out;
        };

        $one = $all();
        foreach (range(1, 6) as $i) {
            $more = $this->product("منتج {$i}", [[$this->dates, 100], [$this->milk, 50]], 140);
            $row = ['measure_unit_id' => $this->grams->id, 'amount' => 10, 'sort_order' => 10 + $i];
            PreparationIngredient::create(['preparation_id' => $this->sauce->id, 'product_id' => $more->id] + $row);
            ProductRecipeIngredient::create(['product_recipe_id' => $this->parfait->recipe->id, 'ingredient_product_id' => $more->id] + $row);
            $this->product("بارفيه {$i}", [[$this->granola, 50], [$more, 50]], 100);
        }
        $this->app->terminate();
        $this->assertSame($one, $all());
    }
}
