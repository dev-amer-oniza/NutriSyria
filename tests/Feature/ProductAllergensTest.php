<?php

namespace Tests\Feature;

use App\Auth\Access;
use App\Enums\Allergen;
use App\Enums\NutritionApprovalStatus as Status;
use App\Filament\Clusters\Brands\Resources\Products\Pages\CreateProduct;
use App\Filament\Clusters\Brands\Resources\Products\Pages\EditProduct;
use App\Filament\Clusters\Brands\Resources\Products\Pages\ListProducts;
use App\Filament\Clusters\Brands\Resources\Products\Pages\ViewProduct;
use App\Filament\Clusters\FoodDatabase\Resources\Food\Pages\EditFood;
use App\Filament\Clusters\FoodDatabase\Resources\Food\Pages\ListFood;
use App\Filament\Clusters\Kitchen\Pages\KitchenRecipeAnalysis;
use App\Filament\Clusters\Kitchen\Resources\Dishes\Pages\EditKitchenDish;
use App\Filament\Resources\RecipeReviews\Pages\EditRecipeReview;
use App\Filament\Resources\RecipeReviews\Pages\ListRecipeReviews;
use App\Models\Brand;
use App\Models\DataSource;
use App\Models\FoodNutrientValue;
use App\Models\Preparation;
use App\Models\PreparationIngredient;
use App\Models\Product;
use App\Models\ProductRecipe;
use App\Models\ProductRecipeIngredient;
use App\Models\User;
use App\Services\Brands\BrandNutritionist;
use App\Services\Nutrition\PreparationReviews;
use App\Services\Nutrition\RecipeAnalysisService;
use App\Services\Nutrition\RecipeReviews;
use App\Services\Nutrition\RecipeSnapshots;
use App\Services\Site\MealCatalog;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Concerns\MealFixtures;
use Tests\TestCase;

/**
 * What a meal holds that people are allergic to is chosen on the meal, by its restaurant or by whoever
 * approves it (the owner's decisions): never on a food (1a), answered before an approval (2a), and
 * changed later with the meal on the site and nobody told (3a), the kitchen's dishes too (4a).
 */
class ProductAllergensTest extends TestCase
{
    use MealFixtures;
    use RefreshDatabase;

    private User $rand;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->setUpMeals();
        DataSource::create(['code' => 'internal_product_recipes', 'name' => 'recipes', 'type' => 'recipe', 'priority' => 0]);
        foreach (['energy_kcal' => 100, 'protein_g' => 10, 'fat_g' => 1, 'carbohydrate_g' => 20] as $code => $amount) {
            FoodNutrientValue::create(['food_source_record_id' => $this->lentils->id, 'nutrient_id' => $this->nutrients[$code]->id,
                'amount_per_100g' => $amount, 'unit' => $this->nutrients[$code]->unit]);
        }

        $this->rand = $this->user(Access::NUTRITIONIST);
        $this->owner = $this->user(Access::BRAND_OWNER);
        $this->brand->managers()->attach($this->owner->id);
        app(BrandNutritionist::class)->assign($this->brand->fresh(), $this->rand->id);
        DB::table('notifications')->delete();
    }

    private function user(string $role): User
    {
        $user = User::forceCreate(['name' => $role, 'email' => uniqid().'@example.com', 'password' => 'x-secret-1', 'is_active' => true, 'email_verified_at' => now()]);
        $user->assignRole($role);

        return $user;
    }

    private function enter(User $user): void
    {
        $this->app->terminate();
        $this->actingAs($user->fresh());
        Filament::setCurrentPanel('admin');
    }

    /**
     * 400 g of lentils, 500 g cooked, in two plates. Nobody answered for its allergens.
     *
     * @param  list<string>|null  $allergens
     */
    private function dish(string $name = 'مجدرة', ?array $allergens = null, ?Brand $brand = null): Product
    {
        $product = Product::create(['brand_id' => ($brand ?? $this->brand)->id, 'name' => $name, 'allergens' => $allergens]);
        $recipe = ProductRecipe::create(['product_id' => $product->id, 'servings' => 2, 'weight_after_cooking_g' => 500]);
        ProductRecipeIngredient::create(['product_recipe_id' => $recipe->id, 'food_source_record_id' => $this->lentils->id,
            'measure_unit_id' => $this->grams->id, 'amount' => 400, 'sort_order' => 1]);
        $this->app->terminate();

        return $product;
    }

    /** On the site; with null, as those approved before their allergens were asked for. */
    private function approvedDish(?array $allergens, ?Brand $brand = null): Product
    {
        $product = $this->dish(allergens: $allergens ?? [], brand: $brand);
        $this->travel(5)->seconds();
        $service = app(RecipeAnalysisService::class);
        $service->approve($product->fresh(), $service->analyze($product->fresh()), $this->rand);
        $product->update(['allergens' => $allergens]);
        $this->travel(5)->seconds();
        $this->app->terminate();
        DB::table('notifications')->delete();

        return $product->fresh();
    }

    private function standing(Product $product): Status
    {
        return Status::of(Status::withApprovalData(Product::query())->findOrFail($product->id));
    }

    private function told(User $user): int
    {
        $this->app->terminate();

        return $user->notifications()->count();
    }

    /** @return list<string> the parts on the bar, in order */
    private function bar(Testable $page): array
    {
        preg_match_all('/role="tab"[^>]*>.*?<span class="fi-tabs-item-label">\s*(.*?)\s*<\/span>/su', $page->html(), $found);

        return $found[1];
    }

    public function test_the_restaurant_chooses_them_on_its_dish_and_the_site_says_them(): void
    {
        $product = $this->approvedDish(null);
        $this->enter($this->owner);

        $page = Livewire::test(EditProduct::class, ['record' => $product->id])->assertSet('data.allergens', [])
            ->assertSee('بس باقي مسبّبات الحساسية')
            // Its ingredients are named beside the choice.
            ->assertSee('راجعها واحد واحد');
        $bar = $this->bar($page);
        $this->assertSame(['مسبّبات الحساسية', 'ملاحظات المراجعة'], array_slice($bar, -2), 'right before the notes');

        $page->set('data.allergens', ['strawberry', 'gluten'])->call('save')->assertHasNoFormErrors();

        $this->assertSame(['gluten', 'strawberry'], $product->fresh()->allergens, 'kept in one order');
        $this->assertSame(Status::Approved, $this->standing($product));
        $this->get(route('site.meals.show', $product))->assertOk()->assertSee('يحتوي على: الغلوتين، الفريز.')->assertDontSee('لم نتحقق بعد');
    }

    public function test_none_of_them_is_an_answer_of_its_own(): void
    {
        $product = $this->approvedDish(null);
        $this->get(route('site.meals.show', $product))->assertSee('لم نتحقق بعد من مسبّبات الحساسية فيها.');

        $this->enter($this->owner);
        $page = Livewire::test(EditProduct::class, ['record' => $product->id])
            // Nothing chosen is not "none".
            ->call('save')->assertHasNoFormErrors();
        $this->assertNull($product->fresh()->allergens);

        $page->set('data.allergens', ['gluten', 'eggs'])
            ->set('data.allergens', ['gluten', 'eggs', 'none'])->assertSet('data.allergens', ['none'])
            ->set('data.allergens', ['none', 'fish'])->assertSet('data.allergens', ['fish'])
            ->set('data.allergens', ['none'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame([], $product->fresh()->allergens);
        $this->get(route('site.meals.show', $product))->assertSee('لا تحتوي على مسبّبات الحساسية الشائعة التي نتابعها.');

        // Read back as it was said, and never taken back to "nobody answered".
        Livewire::test(EditProduct::class, ['record' => $product->id])->assertSet('data.allergens', ['none'])
            ->set('data.allergens', [])->call('save')
            ->assertHasFormErrors(['allergens' => 'required'])->assertSee('اختار اللي فيه، أو «ما فيه ولا واحد».');
        $this->assertSame([], $product->fresh()->allergens);
    }

    public function test_only_the_lists_own_are_accepted(): void
    {
        $product = $this->dish();
        $this->enter($this->owner);

        Livewire::test(EditProduct::class, ['record' => $product->id])
            ->set('data.allergens', ['gluten', 'poison'])->call('save')->assertHasFormErrors();
        $this->assertNull($product->fresh()->allergens);
    }

    public function test_a_new_dish_asks_for_them_once_it_has_a_recipe(): void
    {
        $this->enter($this->owner);

        Livewire::test(CreateProduct::class)
            ->assertSee('و«مسبّبات الحساسية»، واضغط «احفظ»')
            ->assertDontSee('ناقصة')
            ->fillForm(['name' => 'مجدرة', 'allergens' => ['gluten']])
            ->call('create')->assertHasNoFormErrors();
        $this->assertSame(['gluten'], Product::query()->where('name', 'مجدرة')->sole()->allergens);
    }

    public function test_no_dish_is_approved_before_an_answer(): void
    {
        $product = $this->dish();
        $this->assertSame(0, $this->told($this->rand), 'not complete yet');
        $this->assertSame(['مسبّبات الحساسية'], app(RecipeAnalysisService::class)->missing($product->fresh()));
        $this->assertSame(0, app(RecipeReviews::class)->waitingFor($this->rand->fresh()));

        $this->enter($this->rand);
        // Its numbers are right, and shown; the press says what is left.
        Livewire::test(ListRecipeReviews::class)
            ->assertSee('ناقصة: مسبّبات الحساسية')->assertSee('200.00')
            ->callAction(TestAction::make('approve')->table($product))
            ->assertNotified();
        $this->assertSame(Status::Awaiting, $this->standing($product));

        // On its page, the part to fill opens by itself.
        $page = Livewire::test(EditRecipeReview::class, ['record' => $product->id])
            ->assertSee('ناقصة: مسبّبات الحساسية')->call('saveAndApprove');
        $this->assertStringContainsString('recipe-allergens', (string) json_encode($page->effects['xjs'] ?? []));
        $this->assertSame(Status::Awaiting, $this->standing($product));

        $page->set('data.allergens', ['gluten'])->assertDontSee('ناقصة')->call('saveAndApprove')->assertHasNoFormErrors();
        $this->assertSame(Status::Approved, $this->standing($product));
        $this->assertSame(['gluten'], $product->fresh()->allergens);
        $this->assertSame(['gluten'], $product->recipe()->sole()->approved_recipe['allergens'], 'kept with what was approved');
    }

    public function test_the_answer_that_completes_a_dish_asks_for_its_approval_once(): void
    {
        $product = $this->dish();
        $this->enter($this->owner);

        // Said in their list too: what it waits for is theirs to give.
        Livewire::test(ListProducts::class)->assertSee('ناقصة: مسبّبات الحساسية');
        $page = Livewire::test(EditProduct::class, ['record' => $product->id])
            ->assertSee('الوصفة لسا ناقصة: مسبّبات الحساسية.')
            ->set('data.allergens', ['none'])->call('save')->assertHasNoFormErrors();
        $this->assertSame(1, $this->told($this->rand));
        $this->assertSame(1, app(RecipeReviews::class)->waitingFor($this->rand->fresh()));

        $page->set('data.allergens', ['gluten'])->call('save')->assertHasNoFormErrors();
        $this->assertSame(1, $this->told($this->rand), 'they know already');
        Livewire::test(ListProducts::class)->assertDontSee('مسبّبات الحساسية');
    }

    public function test_changed_on_an_approved_dish_it_stays_on_the_site_and_nobody_is_told(): void
    {
        $product = $this->approvedDish(['gluten']);

        $this->enter($this->owner);
        Livewire::test(EditProduct::class, ['record' => $product->id])->set('data.allergens', ['gluten', 'sesame'])->call('save')->assertHasNoFormErrors();
        $this->assertSame(Status::Approved, $this->standing($product));
        $this->assertSame(['gluten', 'sesame'], app(MealCatalog::class)->find($product->id)?->allergens);

        $this->enter($this->rand);
        Livewire::test(EditRecipeReview::class, ['record' => $product->id])->assertSet('data.allergens', ['gluten', 'sesame'])
            ->set('data.allergens', ['sesame'])->call('save')->assertHasNoFormErrors();
        $this->assertSame(Status::Approved, $this->standing($product));
        $this->assertSame(['sesame'], app(MealCatalog::class)->find($product->id)?->allergens);

        $this->assertSame([0, 0], [$this->told($this->owner), $this->told($this->rand)]);
    }

    public function test_a_dish_approved_before_they_were_asked_for_is_not_taken_off_for_them(): void
    {
        $product = $this->approvedDish(null);
        $this->enter($this->rand);
        Livewire::test(ListRecipeReviews::class)->assertSee('مسبّبات الحساسية مو محدّدة')->assertDontSee('ناقصة');

        // Its approver corrects the recipe, still without an answer: approved again, as always.
        $page = Livewire::test(EditRecipeReview::class, ['record' => $product->id])
            ->assertSee('بس مسبّبات الحساسية مو محدّدة')->assertDontSee('ما بتنحفظ هيك');
        $this->travel(5)->seconds();
        $rows = array_keys($page->get('data.recipe.ingredients'));
        $page->set("data.recipe.ingredients.{$rows[0]}.amount", 420)->call('save')->assertHasNoFormErrors()->assertNotified('انحفظت، وهي معتمدة');
        $this->assertSame(Status::Approved, $this->standing($product));

        // And so does a preparation of theirs.
        $cream = Preparation::create(['brand_id' => $this->brand->id, 'name' => 'صوص', 'weight_after_g' => 100]);
        $line = PreparationIngredient::create(['preparation_id' => $cream->id, 'food_source_record_id' => $this->lentils->id, 'measure_unit_id' => $this->grams->id, 'amount' => 100]);
        ProductRecipeIngredient::create(['product_recipe_id' => $product->recipe->id, 'preparation_id' => $cream->id, 'measure_unit_id' => $this->grams->id, 'amount' => 20, 'sort_order' => 2]);
        $service = app(RecipeAnalysisService::class);
        $service->approve($product->fresh(), $service->analyze($product->fresh()), $this->rand, kept: true);
        $this->travel(5)->seconds();
        $before = app(RecipeSnapshots::class)->preparation($cream);
        $line->update(['amount' => 90]);
        app(PreparationReviews::class)->saved($cream->fresh(), $this->rand, $before, [$product->id]);
        $this->assertSame(Status::Approved, $this->standing($product));

        $this->enter($this->owner);
        Livewire::test(ListProducts::class)->assertSee('مسبّبات الحساسية مو محدّدة');
    }

    public function test_an_answer_given_meanwhile_is_never_written_over(): void
    {
        $product = $this->approvedDish(null);
        $this->enter($this->owner);
        $stale = Livewire::test(EditProduct::class, ['record' => $product->id])->set('data.name', 'اسم جديد');

        Product::query()->findOrFail($product->id)->update(['allergens' => ['sesame']]);

        $stale->call('save')->assertNotified('ما انحفظت: الوصفة تغيّرت');
        $this->assertSame(['sesame'], $product->fresh()->allergens);
    }

    public function test_whoever_only_reads_products_changes_nothing(): void
    {
        $product = $this->dish(allergens: ['gluten']);
        $this->signInAs($this->readerOfAllProducts());

        Livewire::test(ViewProduct::class, ['record' => $product->id])->assertFormFieldIsDisabled('allergens')->assertSet('data.allergens', ['gluten']);
    }

    public function test_the_kitchens_dishes_are_asked_too(): void
    {
        $dish = $this->dish('فتة', brand: Brand::platform());
        $this->enter($this->user(Access::SUPER_ADMIN));

        $this->get(KitchenRecipeAnalysis::getUrl().'?product='.$dish->id)->assertOk()
            ->assertSee('ناقصة: مسبّبات الحساسية.')->assertDontSee('اعتماد هذا التحليل كقيمة رسمية');

        Livewire::test(EditKitchenDish::class, ['record' => $dish->getRouteKey()])
            ->assertSee('٤. مسبّبات الحساسية')
            ->call('saveAndApprove')->assertNotified('انحفظت، بس ما اعتُمدت')
            ->set('data.allergens', ['gluten', 'sesame'])->call('saveAndApprove')->assertHasNoFormErrors();
        $this->assertSame(Status::Approved, $this->standing($dish));
        $this->get(route('site.meals.show', $dish))->assertSee('يحتوي على: الغلوتين، السمسم.');
    }

    public function test_a_person_allergic_to_strawberries_is_warned(): void
    {
        $product = $this->approvedDish(['strawberry']);
        $user = $this->user(Access::BRAND_OWNER);
        $user->syncRoles([]);
        $user->profile()->create(['sex' => 'male', 'birth_year' => now()->year - 30, 'height_cm' => 178, 'weight_kg' => 80,
            'daily_life' => 'seated', 'work_days' => 7, 'goal' => 'lose', 'allergies' => [], 'completed_at' => now()]);

        $this->actingAs($user)->get(route('site.profile'))->assertOk()->assertSee(Allergen::Strawberry->label());
        $user->profile->update(['allergies' => ['strawberry']]);

        $this->actingAs($user->fresh())->get(route('site.meals.show', $product))->assertOk()
            ->assertSee('غير مناسبة لك الآن')->assertSee('فيها الفريز، وعندك حساسية منه.');
    }

    public function test_foods_no_longer_ask_for_them(): void
    {
        $this->enter($this->user(Access::SUPER_ADMIN));

        Livewire::test(ListFood::class)->assertOk()->assertDontSee('الحساسية');
        Livewire::test(EditFood::class, ['record' => $this->lentils->food_id])->assertOk()->assertDontSee('الحساسية')
            ->fillForm(['name_ar' => 'عدس أحمر'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('عدس أحمر', $this->lentils->food()->value('name_ar'));
    }
}
