<?php

namespace Tests\Feature;

use App\Auth\Access;
use App\Enums\NutritionApprovalStatus as Status;
use App\Enums\ServingUnit;
use App\Filament\Clusters\Brands\Resources\Brands\Pages\EditBrand;
use App\Filament\Clusters\Brands\Resources\Preparations\Pages\CreatePreparation;
use App\Filament\Clusters\Brands\Resources\Preparations\Pages\EditPreparation;
use App\Filament\Clusters\Brands\Resources\Products\Pages\EditProduct;
use App\Filament\Clusters\Brands\Resources\Products\Pages\ListProducts;
use App\Filament\Clusters\Brands\Resources\Products\Schemas\IngredientRows;
use App\Filament\Resources\PreparationReviews\Pages\EditPreparationReview;
use App\Filament\Resources\RecipeReviews\Pages\EditRecipeReview;
use App\Filament\Resources\RecipeReviews\Pages\ListRecipeReviews;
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
use App\Services\Nutrition\RecipePreview;
use App\Services\Nutrition\RecipeSnapshots;
use App\Services\Site\MealCatalog;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Concerns\MealFixtures;
use Tests\TestCase;

/**
 * A preparation made of the restaurant's own products (the owner's decisions 1a 2a 3a): صوص
 * الكرانولا has the granola it sells. Counted from the granola's own recipe, never inside itself,
 * never another restaurant's, and moving every meal it ends up in.
 */
class ProductsInPreparationsTest extends TestCase
{
    use MealFixtures;
    use RefreshDatabase;

    private FoodSourceRecord $dates;

    private FoodSourceRecord $milk;

    private User $owner;

    private User $rand;

    /** كرانولا: 300 g of dates and 200 g of milk that weigh 400 g once baked: 240 kcal per 100 g. */
    private Product $granola;

    /** صوص الكرانولا: 100 g of the granola and 100 g of milk: 150 kcal per 100 g. */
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

    /** @param  list<array{0: FoodSourceRecord|Preparation, 1: float}>  $lines */
    private function product(string $name, array $lines, ?float $weight, ?Brand $brand = null): Product
    {
        $this->travel(5)->seconds();
        $product = Product::create(['brand_id' => ($brand ?? $this->brand)->id, 'name' => $name, 'allergens' => []]);
        $recipe = ProductRecipe::create(['product_id' => $product->id, 'servings' => 2, 'weight_after_cooking_g' => $weight]);
        foreach ($lines as $i => [$what, $grams]) {
            ProductRecipeIngredient::create(['product_recipe_id' => $recipe->id, 'measure_unit_id' => $this->grams->id, 'amount' => $grams, 'sort_order' => $i + 1,
                ...($what instanceof Preparation ? ['preparation_id' => $what->id] : ['food_source_record_id' => $what->id])]);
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

    /** What the page shows, and what the ingredient field of its first row offers and finds. */
    private function sent(Testable $page): string
    {
        $path = $page->instance() instanceof EditProduct ? 'recipe.ingredients' : 'ingredients';
        $row = array_key_first((array) $page->get("data.{$path}"));
        $field = $page->instance()->getSchema('form')->getComponent("{$path}.{$row}.food_source_record_id");
        assert($field instanceof Select);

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

    /** By hand: granola 960 kcal in 400 g; the sauce 240 + 60 in 200 g; the recipe 100 + 150 for 2. */
    public function test_it_is_counted_from_its_own_recipe_at_its_cooked_weight(): void
    {
        $this->assertEqualsWithDelta(125, $this->kcalPerSale($this->cup()), 0.0001);

        $sauce = app(RecipePreview::class)->per100g(['ingredients' => [$this->typed("m{$this->granola->id}", 100), $this->typed($this->milk->id, 100)]], $this->brand->id);
        $this->assertEqualsWithDelta(300, $sauce['whole']['energy_kcal'], 0.0001);
        $this->assertEqualsWithDelta(150, $sauce['per100g']['energy_kcal'], 0.0001);
        $this->assertEqualsWithDelta(200, $sauce['grams'], 0.0001);
        $this->assertSame([], $sauce['unusable']);
    }

    /** A product holding a preparation that holds a product: every level at its own weight. */
    public function test_it_goes_as_deep_as_it_was_written(): void
    {
        // كاسة is 250 kcal in 200 g; 80 g of it hold 100 kcal, and the 20 g of milk 12.
        $mix = $this->preparation('خلطة', [[$this->cup(), 80], [$this->milk, 20]]);

        $this->assertEqualsWithDelta((112 + 100) / 2, $this->kcalPerSale($this->product('طبق', [[$mix, 100], [$this->lentils, 100]], 200)), 0.0001);
    }

    public function test_a_product_with_an_unfinished_recipe_is_offered_and_never_counted_as_zero(): void
    {
        $this->granola->recipe->update(['weight_after_cooking_g' => null]);
        $cup = $this->cup();
        $result = app(RecipeAnalysisService::class)->analyze($cup->fresh());

        $this->assertFalse($result->canSaveOfficialValue());
        $this->assertStringContainsString('وصفة «كرانولا» ناقصة: وزن الطبخة بعد الطبخ', $result->unconvertedIngredients[0]['problem']);

        // Its owner reads why on the row and under the numbers, and the preparation still saves.
        $this->enter($this->owner);
        Livewire::test(EditPreparation::class, ['record' => $this->sauce->id])
            ->assertSee('⚠ وصفته ناقصة')->assertSee('وصفة «كرانولا» ناقصة: وزن الطبخة بعد الطبخ')
            ->call('save')->assertHasNoFormErrors();

        // An approver cannot sign the meal either.
        $this->enter($this->rand);
        Livewire::test(EditRecipeReview::class, ['record' => $cup->id])->call('saveAndApprove');
        $this->assertNotSame(Status::Approved, $this->standing($cup));
    }

    public function test_only_grams_or_kilos(): void
    {
        $cup = MeasureUnit::create(['code' => 'cup', 'name_ar' => 'كوب', 'dimension' => 'household']);
        $row = ['measure_unit_id' => $cup->id] + $this->typed("m{$this->granola->id}", 1);

        $this->enter($this->owner);
        $page = Livewire::test(CreatePreparation::class)->fillForm(['name' => 'صوص', 'ingredients' => [$row]])->assertDontSee('= 1 غ');
        $page->assertSee('⚠');
    }

    public function test_an_impossible_product_inside_is_the_one_named(): void
    {
        // 253 g of macros in 200 g of granola; the milk beside it would hide it in the sauce.
        $cup = $this->cup();
        $this->granola->recipe->update(['weight_after_cooking_g' => 200]);

        $result = app(RecipeAnalysisService::class)->analyze($cup->fresh());
        $this->assertStringContainsString('كرانولا', (string) $result->impossible(ServingUnit::Plate));
        $this->enter($this->rand);
        Livewire::test(EditRecipeReview::class, ['record' => $cup->id])->call('saveAndApprove');
        $this->assertSame(Status::Awaiting, $this->standing($cup));

        $this->enter($this->owner);
        Livewire::test(EditPreparation::class, ['record' => $this->sauce->id])->assertSee((string) $result->impossibleMade());
    }

    // ---- the form

    public function test_the_owner_picks_a_product_and_it_is_kept_as_one(): void
    {
        $this->enter($this->owner);
        $page = Livewire::test(CreatePreparation::class);
        $this->assertOffers($page, 'كرانولا · منتجي');
        $page->fillForm(['name' => 'حشوة', 'ingredients' => [$this->typed("m{$this->granola->id}", 50), $this->typed($this->milk->id, 10)]])
            ->assertSee('= 50 غ')
            ->call('create')->assertHasNoFormErrors();

        $rows = Preparation::query()->where('name', 'حشوة')->sole()->ingredients;
        $this->assertSame([$this->granola->id, null], $rows->pluck('product_id')->all());
        $this->assertSame([null, $this->milk->id], $rows->pluck('food_source_record_id')->all());

        // Opened again it is still the product; changed to a food, the column empties.
        $page = Livewire::test(EditPreparation::class, ['record' => $rows[0]->preparation_id]);
        $path = "data.ingredients.record-{$rows[0]->id}.food_source_record_id";
        $page->assertSet($path, "m{$this->granola->id}")->set($path, $this->dates->id)->call('save')->assertHasNoFormErrors();
        $this->assertSame([null, $this->dates->id], [$rows[0]->fresh()->product_id, $rows[0]->fresh()->food_source_record_id]);
    }

    public function test_an_empty_row_is_left_out_and_a_started_one_asks_for_the_rest(): void
    {
        $this->enter($this->owner);
        $empty = ['food_source_record_id' => null, 'amount' => null, 'measure_unit_id' => null, 'food_portion_id' => null];
        Livewire::test(CreatePreparation::class)
            ->fillForm(['name' => 'حشوة', 'ingredients' => ['a' => $this->typed("m{$this->granola->id}", 50), 'b' => $empty]])
            ->call('create')->assertHasNoFormErrors();
        $this->assertSame([$this->granola->id], Preparation::query()->where('name', 'حشوة')->sole()->ingredients->pluck('product_id')->all());

        Livewire::test(CreatePreparation::class)
            ->fillForm(['name' => 'صلصة', 'ingredients' => ['a' => ['food_source_record_id' => "m{$this->granola->id}"] + $empty]])
            ->call('create')->assertHasFormErrors(['ingredients.a.amount', 'ingredients.a.measure_unit_id']);
    }

    public function test_whoever_approves_reads_and_writes_it_by_its_name(): void
    {
        $this->cup();
        $this->enter($this->rand);
        $page = Livewire::test(EditPreparationReview::class, ['record' => $this->sauce->id]);
        $this->assertOffers($page, 'كرانولا (منتج)');
        $this->assertNowhere($page, 'كرانولا · منتجي');
        $page->call('save')->assertHasNoFormErrors();
        Livewire::test(EditRecipeReview::class, ['record' => Product::query()->where('name', 'كاسة')->value('id')])
            ->assertSee('صوص الكرانولا')->assertSee('كرانولا');
    }

    // ---- never inside itself

    public function test_what_would_be_inside_itself_is_neither_offered_nor_accepted(): void
    {
        $cup = $this->cup();
        $this->enter($this->owner);

        // The sauce is in كاسة, so كاسة cannot go in the sauce…
        $page = Livewire::test(EditPreparation::class, ['record' => $this->sauce->id]);
        $this->assertOffers($page, 'كرانولا · منتجي');
        $this->assertNowhere($page, 'كاسة · منتجي');
        $page->set('data.ingredients', ['new' => $this->typed("m{$cup->id}", 10)])->call('save')
            ->assertHasFormErrors(['ingredients.new.food_source_record_id']);

        // …and the granola is in the sauce, so the sauce cannot go in the granola.
        $this->preparation('كريمة', [[$this->milk, 100]]);
        $page = Livewire::test(EditProduct::class, ['record' => $this->granola->id]);
        $this->assertOffers($page, 'كريمة · تحضيري');
        $this->assertNowhere($page, 'صوص الكرانولا');
        $rows = $page->get('data.recipe.ingredients');
        $page->set('data.recipe.ingredients', $rows + ['new' => $this->typed("p{$this->sauce->id}", 10)])->call('save')
            ->assertHasFormErrors(['recipe.ingredients.new.food_source_record_id']);
        $this->assertSame(2, $this->granola->recipe->ingredients()->count());
    }

    /** Two people could still close a loop at the same moment: it says so, and nothing spins. */
    public function test_a_loop_in_the_data_is_told_and_never_endless(): void
    {
        ProductRecipeIngredient::create(['product_recipe_id' => $this->granola->recipe->id, 'preparation_id' => $this->sauce->id,
            'measure_unit_id' => $this->grams->id, 'amount' => 10, 'sort_order' => 3]);

        $result = app(RecipeAnalysisService::class)->analyze($this->granola->fresh());
        $this->assertFalse($result->canSaveOfficialValue());
        $this->assertStringContainsString('صار جوّا حاله', $result->unconvertedIngredients[0]['problem']);
        $this->assertSame([], app(MadeGraph::class)->uses([$this->sauce->id], [$this->granola->id])['products']);

        $this->enter($this->owner);
        Livewire::test(EditPreparation::class, ['record' => $this->sauce->id])->assertSee('صار جوّا حاله');
        Livewire::test(EditProduct::class, ['record' => $this->granola->id])->assertOk();
    }

    // ---- never another restaurant's

    public function test_another_restaurants_product_is_not_offered_not_accepted_and_not_named(): void
    {
        $else = Brand::create(['name' => 'غيره']);
        $secret = $this->product('خلطة سرّية', [[$this->dates, 100]], 100, $else);

        $this->enter($this->owner);
        $page = Livewire::test(CreatePreparation::class)->fillForm(['name' => 'صوص', 'ingredients' => ['new' => $this->typed("m{$secret->id}", 100)]]);
        // Not in the live numbers before the save either: 280 kcal would tell its recipe.
        $this->assertStringNotContainsString('280', (string) preg_replace('/\s+/u', ' ', strip_tags($page->html())));
        $this->assertNowhere($page, 'خلطة سرّية');
        $page->call('create')->assertHasFormErrors(['ingredients.new.food_source_record_id']);
        $this->assertNowhere($page, 'خلطة سرّية');
        $this->assertDatabaseMissing('preparations', ['name' => 'صوص']);

        // Naming the other brand on the page opens nothing of it.
        $this->assertSame([], IngredientRows::ownOptions($this->pageOf($else->id), 'm'));
        $this->assertNull(IngredientRows::ownBrand($this->pageOf($else->id)));

        // Even a row forced into the database says nothing of what it is.
        PreparationIngredient::query()->where('preparation_id', $this->sauce->id)->whereNotNull('product_id')->update(['product_id' => $secret->id]);
        $this->assertNowhere(Livewire::test(EditPreparation::class, ['record' => $this->sauce->id]), 'خلطة سرّية', '280.00');
        $result = app(RecipeAnalysisService::class)->analyze($this->cup()->fresh());
        $this->assertFalse($result->canSaveOfficialValue());
        $this->assertStringNotContainsString('خلطة سرّية', json_encode($result->unconvertedIngredients, JSON_UNESCAPED_UNICODE));

        $this->assertStringNotContainsString('خلطة سرّية', (string) json_encode(app(RecipeSnapshots::class)->one(Product::query()->where('name', 'كاسة')->sole()), JSON_UNESCAPED_UNICODE));

        // Nor to the nutritionist of this restaurant only.
        $this->enter($this->rand);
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
        // The brand of a saved preparation is its own, whatever the page says.
        $page = Livewire::test(EditPreparation::class, ['record' => $this->sauce->id])->set('data.brand_id', $second->id);
        $this->assertNowhere($page, 'معمول');
        $page->set('data.ingredients', ['new' => $this->typed("m{$theirs->id}", 10)])->call('save')
            ->assertHasFormErrors(['ingredients.new.food_source_record_id']);

        // On a new one the list follows the restaurant picked.
        $page = Livewire::test(CreatePreparation::class)->fillForm(['brand_id' => $second->id]);
        $this->assertOffers($page, 'معمول · منتجي');
        $this->assertNowhere($page, 'كرانولا · منتجي');
    }

    // ---- approval

    public function test_its_restaurant_reads_which_other_meals_leave_before_saving(): void
    {
        $cup = $this->approved($this->cup());
        $this->approved($this->granola);
        $this->enter($this->owner);
        $page = Livewire::test(EditProduct::class, ['record' => $this->granola->id]);
        $this->travel(5)->seconds();
        $page->set($this->datesRow(), 200)->call('save')->assertActionMounted('confirmChange')
            ->assertMountedActionModalSee(['وجبتين رح ينشالوا من المنيو', 'تمر من 300 غ لـ 200 غ', '«كرانولا» مستعمل بتحضير: صوص الكرانولا', 'كاسة', 'رند'])->assertNotNotified();

        // Asked, and nothing kept yet.
        $this->assertSame([Status::Approved, Status::Approved], [$this->standing($this->granola), $this->standing($cup)]);
        $this->assertCount(0, $this->bell($this->rand));

        $page->callMountedAction()->assertHasNoFormErrors()->assertNotified();
        $this->assertSame([Status::Changed, Status::Changed], [$this->standing($this->granola), $this->standing($cup)]);
        $this->assertSame([], app(MealCatalog::class)->meals());
        // One notice for all of it.
        $this->assertStringContainsString('كاسة', implode(' ', $this->bell($this->rand)->sole()));
    }

    public function test_it_asks_nothing_when_no_other_meal_leaves(): void
    {
        $cup = $this->approved($this->cup());
        $this->approved($this->granola);
        $this->enter($this->owner);

        // Its name and how many it makes change nothing in a gram of it.
        $page = Livewire::test(EditProduct::class, ['record' => $this->granola->id]);
        $this->travel(5)->seconds();
        $page->fillForm(['name' => 'كرانولا بالتمر', 'recipe.servings' => 5])->call('save')->assertActionNotMounted()->assertHasNoFormErrors();
        $this->assertSame(Status::Approved, $this->standing($cup));
        $this->assertSame(Status::Changed, $this->standing($this->granola));

        // The meal it is in is hidden: nothing leaves the menu.
        $cup->update(['is_active' => false]);
        $page = Livewire::test(EditProduct::class, ['record' => $this->granola->id]);
        $this->travel(5)->seconds();
        $page->set($this->datesRow(), 200)->call('save')->assertActionNotMounted()->assertHasNoFormErrors();
        $this->assertSame(Status::Changed, $this->standing($cup));
    }

    public function test_whoever_approves_corrects_it_and_the_meals_with_it_stay_approved(): void
    {
        $cup = $this->approved($this->cup());
        $waiting = $this->cup('كاسة كبيرة');
        $this->approved($this->granola);
        $this->enter($this->rand);
        $page = Livewire::test(EditRecipeReview::class, ['record' => $this->granola->id]);
        $this->travel(5)->seconds();
        // 200 g of dates: 560 + 120 = 680 kcal in 400 g, 170 per 100 g.
        $page->set($this->datesRow(), 200)->call('save')->assertActionNotMounted()->assertHasNoFormErrors()->assertNotified('انحفظت، وهي معتمدة');

        $this->assertSame([Status::Approved, Status::Approved, Status::Awaiting], array_map($this->standing(...), [$this->granola, $cup, $waiting]));
        $this->assertEqualsWithDelta(170, $this->officialKcal($this->granola), 0.001);
        // The sauce 170 + 60 in 200 g; the cup 100 + 115 in 200 g.
        $this->assertEqualsWithDelta(107.5, $this->officialKcal($cup), 0.001);

        $notice = $this->bell($this->owner)->sole();
        $this->assertStringContainsString('تمر من 300 غ لـ 200 غ', $notice['body']);
        $this->assertStringContainsString('كاسة', $notice['body']);
        $this->assertStringNotContainsString('كاسة كبيرة', $notice['body']);
        $this->assertCount(0, $this->bell($this->rand));
    }

    public function test_a_correction_that_would_spoil_a_meal_with_it_is_not_saved_at_all(): void
    {
        $cup = $this->approved($this->cup());
        $this->enter($this->rand);
        // The granola itself waits: only the cup would break.
        $page = Livewire::test(EditRecipeReview::class, ['record' => $this->granola->id]);
        $this->travel(5)->seconds();
        $page->fillForm(['recipe.weight_after_cooking_g' => 100])->call('save')->assertNotified('ما انحفظت');

        $this->assertEqualsWithDelta(400, (float) $this->granola->recipe->fresh()->weight_after_cooking_g, 0.001);
        $this->assertSame(Status::Approved, $this->standing($cup));
        $this->assertEqualsWithDelta(125, $this->officialKcal($cup), 0.001);
    }

    public function test_a_preparation_reaches_the_meals_made_with_a_product_that_has_it(): void
    {
        // The sauce is in كاسة, كاسة in خلطة, and خلطة in طبق.
        $cup = $this->approved($this->cup());
        $dish = $this->approved($this->product('طبق', [[$this->preparation('خلطة', [[$cup, 80], [$this->milk, 20]]), 100], [$this->lentils, 100]], 200));

        $this->enter($this->rand);
        Livewire::withQueryParams(['preparation' => $this->sauce->id])->test(ListRecipeReviews::class)->assertCanSeeTableRecords([$cup, $dish])->assertCanNotSeeTableRecords([$this->granola]);

        $page = Livewire::test(EditPreparationReview::class, ['record' => $this->sauce->id]);
        $row = PreparationIngredient::query()->where('preparation_id', $this->sauce->id)->where('food_source_record_id', $this->milk->id)->sole();
        $this->travel(5)->seconds();
        // 240 + 180 in 400 g: 105 per 100 g. The cup 205 in 200; the dish (82 + 12 + 100) in 200.
        $page->set("data.ingredients.record-{$row->id}.amount", 300)->call('save')->assertHasNoFormErrors()->assertNotified('انحفظ التحضير');
        $this->assertEqualsWithDelta(102.5, $this->officialKcal($cup), 0.001);
        $this->assertEqualsWithDelta(97, $this->officialKcal($dish), 0.001);
        $this->assertSame([Status::Approved, Status::Approved], [$this->standing($cup), $this->standing($dish)]);
    }

    // ---- held by the preparation

    public function test_it_is_not_deleted_nor_moved_while_a_preparation_has_it(): void
    {
        $this->enter($this->owner);
        Livewire::test(EditProduct::class, ['record' => $this->granola->id])->callAction(DeleteAction::class);
        $free = $this->product('شوربة', [[$this->lentils, 100]], 100);
        Livewire::test(ListProducts::class)->selectTableRecords([$this->granola->id, $free->id])->callAction(TestAction::make('delete')->table()->bulk());
        $this->assertModelExists($this->granola);
        $this->assertStringContainsString('صوص الكرانولا', (string) $this->granola->deletionBlocker());

        $second = Brand::create(['name' => 'الفرع التاني']);
        $second->managers()->attach($this->owner->id);
        $this->enter($this->owner);
        Livewire::test(EditProduct::class, ['record' => $this->granola->id])->fillForm(['brand_id' => $second->id])->call('save')->assertHasFormErrors(['brand_id']);
        $this->assertSame($this->brand->id, (int) $this->granola->fresh()->brand_id);

        PreparationIngredient::query()->where('product_id', $this->granola->id)->delete();
        Livewire::test(EditProduct::class, ['record' => $this->granola->id])->callAction(DeleteAction::class);
        $this->assertModelMissing($this->granola);
    }

    public function test_a_client_is_still_deleted_with_all_of_it(): void
    {
        $this->cup();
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
        $page = Livewire::test(EditProduct::class, ['record' => $cup->id]);
        $this->assertSame(['كرانولا' => ['holds' => ['الغلوتين', 'المكسرات'], 'left' => true]], $page->instance()->allergensInside());
        $page->assertSee('الغلوتين، المكسرات')->assertSee('تأكد إنك اخترتها فوق');

        // Told, never put in the answer (decision 3a), and quiet once it is there.
        $page->call('save')->assertHasNoFormErrors();
        $this->assertSame([], $cup->fresh()->allergens);
        $page->set('data.allergens', ['gluten', 'tree_nuts'])->assertDontSee('تأكد إنك اخترتها فوق');

        $this->granola->update(['allergens' => null]);
        Livewire::test(EditProduct::class, ['record' => $cup->id])->assertSee('لسا ما انحدّدت مسبّباتها');
        $this->granola->update(['allergens' => []]);
        $this->assertSame([], Livewire::test(EditProduct::class, ['record' => $cup->id])->instance()->allergensInside());
    }

    public function test_the_site_names_the_preparation_only_and_marks_what_is_estimated(): void
    {
        $cup = $this->approved($this->cup());
        $meal = collect(app(MealCatalog::class)->meals())->firstWhere('id', $cup->id);
        $this->assertContains('صوص الكرانولا', $meal->ingredients);
        $this->assertNotContains('كرانولا', $meal->ingredients);
        $this->assertSame('calculated', $meal->verification);

        // A stand-in food three levels down still makes the meal an estimate.
        $this->dates->update(['notes' => 'مقاربة: تمر | FDC: 1']);
        $this->assertSame('estimated', collect(app(MealCatalog::class)->meals())->firstWhere('id', $cup->id)->verification);
    }

    // ---- queries

    public function test_the_pages_cost_the_same_however_many_products_are_used(): void
    {
        $this->enter($this->owner);
        $cost = function (): int {
            $this->app->forgetScopedInstances();
            Cache::flush();
            DB::flushQueryLog();
            DB::enableQueryLog();
            Livewire::test(EditPreparation::class, ['record' => $this->sauce->id])->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $cost();
        $one = $cost();
        foreach (range(1, 6) as $i) {
            $more = $this->product("منتج {$i}", [[$this->dates, 100], [$this->milk, 50]], 140);
            PreparationIngredient::create(['preparation_id' => $this->sauce->id, 'product_id' => $more->id, 'measure_unit_id' => $this->grams->id, 'amount' => 10, 'sort_order' => 10 + $i]);
        }
        $this->assertSame($one, $cost());

        $table = function (): int {
            $this->app->forgetScopedInstances();
            Cache::flush();
            DB::flushQueryLog();
            DB::enableQueryLog();
            Livewire::test(ListRecipeReviews::class)->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $this->cup();
        $this->enter($this->rand);
        $table();
        $one = $table();
        foreach (range(1, 6) as $i) {
            $this->cup("كاسة {$i}");
        }
        $this->app->terminate();
        $this->assertSame($one, $table());
    }
}
