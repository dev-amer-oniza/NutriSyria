<?php

namespace Tests\Feature;

use App\Auth\Access;
use App\Filament\Clusters\AccessControl\Resources\Users\Pages\EditUser;
use App\Filament\Clusters\Brands\BrandsCluster;
use App\Filament\Clusters\Brands\Pages\RecipeAnalysis;
use App\Filament\Clusters\Brands\Resources\Brands\Pages\EditBrand;
use App\Filament\Clusters\Brands\Resources\Products\Pages\EditProduct;
use App\Filament\Clusters\Brands\Resources\Products\ProductResource;
use App\Filament\Resources\RecipeReviews\Pages\ListRecipeReviews;
use App\Filament\Resources\RecipeReviews\RecipeReviewResource;
use App\Models\Brand;
use App\Models\DataSource;
use App\Models\FoodNutrientValue;
use App\Models\Product;
use App\Models\ProductRecipe;
use App\Models\ProductRecipeIngredient;
use App\Models\User;
use App\Services\Brands\BrandNutritionist;
use App\Services\Nutrition\ProductReviewNotes;
use App\Services\Nutrition\RecipeAnalysisService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\MealFixtures;
use Tests\TestCase;

/**
 * A client linked to a nutritionist (the owner's decisions 1a 2a and the rules around them): the
 * link gives them that client's recipes to approve and nothing else, they hear once per review and
 * only about complete recipes, and the reviewers stay as a silent backup.
 */
class BrandNutritionistTest extends TestCase
{
    use MealFixtures;
    use RefreshDatabase;

    private User $rand;

    private User $reviewer;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->setUpMeals();
        DataSource::create(['code' => 'internal_product_recipes', 'name' => 'recipes', 'type' => 'recipe', 'priority' => 0]);
        foreach (['energy_kcal' => 116, 'protein_g' => 9, 'fat_g' => 0.4, 'carbohydrate_g' => 20] as $code => $amount) {
            FoodNutrientValue::create(['food_source_record_id' => $this->lentils->id, 'nutrient_id' => $this->nutrients[$code]->id,
                'amount_per_100g' => $amount, 'unit' => $this->nutrients[$code]->unit]);
        }

        $this->rand = $this->user(Access::NUTRITIONIST, 'رند');
        $this->reviewer = $this->user(Access::REVIEWER, 'مراجع');
        $this->owner = $this->user(Access::BRAND_OWNER, 'أبو عبدو');
        $this->brand->managers()->attach($this->owner->id);
    }

    private function user(string $role, string $name): User
    {
        $user = User::forceCreate(['name' => $name, 'email' => uniqid().'@example.com', 'password' => 'x-secret-1', 'is_active' => true, 'email_verified_at' => now()]);
        $user->assignRole($role);

        return $user;
    }

    /** A recipe of 300 g of lentils, complete unless its cooked weight is left out. */
    private function dish(string $name, ?float $weight = 500, ?Brand $brand = null): Product
    {
        $this->travel(1)->seconds(); // notices are read in order, and their dates have no fractions
        $product = Product::create(['brand_id' => ($brand ?? $this->brand)->id, 'name' => $name, 'allergens' => []]);
        $recipe = ProductRecipe::create(['product_id' => $product->id, 'servings' => 2, 'weight_after_cooking_g' => $weight]);
        ProductRecipeIngredient::create(['product_recipe_id' => $recipe->id, 'food_source_record_id' => $this->lentils->id,
            'measure_unit_id' => $this->grams->id, 'amount' => 300, 'sort_order' => 1]);

        return $product;
    }

    private function link(?User $nutritionist, ?Brand $brand = null): void
    {
        $this->travel(1)->seconds();
        app(BrandNutritionist::class)->assign(($brand ?? $this->brand)->fresh(), $nutritionist?->id);
    }

    /** @return list<string> titles in the person's panel bell, oldest first */
    private function bell(User $user): array
    {
        return $user->notifications()->reorder()->orderBy('created_at')->orderBy('id')->get()->pluck('data.title')->all();
    }

    private function enter(User $user): User
    {
        $user = User::findOrFail($user->id);
        $this->actingAs($user);
        Filament::setCurrentPanel('admin');

        return $user;
    }

    private function approve(Product $product, User $by): void
    {
        $service = app(RecipeAnalysisService::class);
        $service->approve($product->fresh(), $service->analyze($product->fresh()), $by);
    }

    public function test_the_link_opens_that_clients_recipes_only(): void
    {
        $other = Brand::create(['name' => 'مطعم آخر']);
        $mine = $this->dish('مجدرة');
        $theirs = $this->dish('فول', brand: $other);
        $kitchen = $this->dish('فتة', brand: Brand::platform());

        $rand = $this->enter($this->rand);
        $this->assertFalse($rand->can('viewAny', Product::class));
        $this->assertFalse($rand->can('approveNutrition', $mine));

        $this->link($this->rand);
        $rand = $this->enter($this->rand);
        $this->assertTrue($rand->can('viewAny', Product::class));
        $this->assertTrue($rand->can('view', $mine));
        $this->assertTrue($rand->can('approveNutrition', $mine));
        $this->assertTrue($rand->can('sendReviewNote', $mine));
        foreach (['update', 'delete', 'resolveReviewNote'] as $ability) {
            $this->assertFalse($rand->can($ability, $mine), $ability);
        }
        $this->assertFalse($rand->can('create', Product::class));
        foreach ([$theirs, $kitchen] as $product) {
            $this->assertFalse($rand->can('view', $product));
            $this->assertFalse($rand->can('approveNutrition', $product));
        }

        $this->assertSame([$mine->id], ProductResource::getEloquentQuery()->pluck('id')->all());
        // Their list is «اعتماد الوصفات», not the menus; the old links lead there.
        $this->get(ProductResource::getUrl('index'))->assertRedirect(RecipeReviewResource::getUrl('index'));
        $this->get(ProductResource::getUrl('view', ['record' => $mine]))->assertRedirect(RecipeReviewResource::getUrl('edit', ['record' => $mine]));
        Livewire::test(ListRecipeReviews::class)->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$theirs, $kitchen]);
        foreach ([$theirs, $kitchen] as $product) {
            $this->get(RecipeReviewResource::getUrl('edit', ['record' => $product]))->assertNotFound();
        }
        $this->get(RecipeAnalysis::getUrl().'?product='.$theirs->id)->assertNotFound();
        $this->get(ProductResource::getUrl('view', ['record' => $theirs]))->assertNotFound();
        $this->get(RecipeReviewResource::getUrl('edit', ['record' => $mine]))->assertOk()->assertSee('بانتظار اعتمادك');
        $this->assertFalse(BrandsCluster::shouldRegisterNavigation());
    }

    public function test_they_approve_it_from_the_analysis_and_the_reviewer_still_can(): void
    {
        $this->link($this->rand);
        $first = $this->dish('مجدرة');
        $second = $this->dish('شوربة');

        $this->enter($this->rand);
        $this->get(RecipeAnalysis::getUrl().'?product='.$first->id)->assertOk();
        Livewire::withQueryParams(['product' => $first->id])->test(RecipeAnalysis::class)->call('approveAnalysis');
        $this->assertSame($this->rand->id, (int) $first->recipe()->value('nutrition_approved_by'));

        $this->assertTrue(User::findOrFail($this->reviewer->id)->can('approveNutrition', $second));
    }

    public function test_the_linked_nutritionist_hears_once_and_the_reviewers_do_not(): void
    {
        $this->link($this->rand);
        $this->dish('مجدرة');
        $this->app->terminate();

        $this->assertSame(['صرت المسؤول عن اعتماد وصفات «بيت المجدرة»', '«مجدرة» من بيت المجدرة ينتظر اعتمادك'], $this->bell($this->rand));
        $this->assertSame([], $this->bell($this->reviewer));

        // Edited again before anyone looked: the same review.
        ProductRecipeIngredient::first()->update(['amount' => 320]);
        $this->app->terminate();
        $this->assertCount(2, $this->bell($this->rand));
    }

    public function test_an_incomplete_recipe_is_told_to_nobody_until_it_is_complete(): void
    {
        $product = $this->dish('مجدرة', weight: null);
        $this->app->terminate();
        $this->assertSame([], $this->bell($this->reviewer));

        // The owner writes the missing weight on the product's own page.
        $this->enter($this->owner);
        Livewire::test(EditProduct::class, ['record' => $product->id])
            ->assertSee('الوصفة لسا ناقصة')
            ->assertSee('وزن الطبخة بعد الطبخ')
            ->fillForm(['recipe.weight_after_cooking_g' => 500])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertSee('الوصفة عند مراجع الوصفات هلّق.');
        $this->assertSame(['«مجدرة» من بيت المجدرة ينتظر اعتمادك'], $this->bell($this->reviewer));

        // Taken out again, then written again: it is announced again.
        $product->recipe()->first()->update(['weight_after_cooking_g' => null]);
        $this->app->terminate();
        $this->assertNull($product->recipe()->value('review_requested_at'));
        $product->recipe()->first()->update(['weight_after_cooking_g' => 480]);
        $this->app->terminate();
        $this->assertCount(2, $this->bell($this->reviewer));
    }

    public function test_several_recipes_saved_together_make_one_notice(): void
    {
        $this->link($this->rand);
        foreach (['مجدرة', 'شوربة', 'سلطة'] as $name) {
            $this->dish($name);
        }
        $this->app->terminate();

        $this->assertSame('3 وجبات من بيت المجدرة تنتظر اعتمادك', $this->bell($this->rand)[1]);
        $this->assertCount(2, $this->bell($this->rand));
    }

    public function test_linking_hands_over_what_waits_and_leaves_what_is_approved(): void
    {
        $waiting = [$this->dish('مجدرة'), $this->dish('شوربة')];
        $this->dish('بلا وزن', weight: null);
        $approved = $this->dish('سلطة');
        $this->app->terminate();
        $this->travel(1)->minutes();
        $this->approve($approved, $this->reviewer);

        $this->enter($this->user(Access::SUPER_ADMIN, 'مدير'));
        Livewire::test(EditBrand::class, ['record' => $this->brand->id])
            ->fillForm(['owner_id' => $this->owner->id, 'nutritionist_id' => $this->rand->id])
            ->assertSee('عنده وجبتين بانتظار الاعتماد')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($this->rand->id, (int) $this->brand->fresh()->nutritionist_id);
        $notice = $this->rand->notifications()->sole();
        $this->assertSame('صرت المسؤول عن اعتماد وصفات «بيت المجدرة»', $notice->data['title']);
        $this->assertStringContainsString('وجبتين', $notice->data['body']);
        $this->assertSame($this->reviewer->id, (int) $approved->recipe()->value('nutrition_approved_by'));

        // Unlinked: they go back to the reviewers in one notice, and the rights go with the link.
        $before = count($this->bell($this->reviewer));
        Livewire::test(EditBrand::class, ['record' => $this->brand->id])->fillForm(['nutritionist_id' => null])->call('save')->assertHasNoFormErrors();
        $this->assertNull($this->brand->fresh()->nutritionist_id);
        $this->assertSame('وجبتين من بيت المجدرة تنتظر اعتمادك', collect($this->bell($this->reviewer))->get($before));
        $this->assertFalse(User::findOrFail($this->rand->id)->can('view', $waiting[0]));
    }

    public function test_only_an_active_nutritionist_can_be_linked_and_only_by_the_admin(): void
    {
        $stopped = $this->user(Access::NUTRITIONIST, 'موقوف');
        $stopped->update(['is_active' => false]);
        $this->enter($this->user(Access::SUPER_ADMIN, 'مدير'));
        foreach ([$stopped, $this->reviewer, $this->owner] as $user) {
            Livewire::test(EditBrand::class, ['record' => $this->brand->id])
                ->fillForm(['nutritionist_id' => $user->id])->call('save')->assertHasFormErrors(['nutritionist_id']);
        }

        // The restaurant's owner does not see the field, and a made-up request changes nothing.
        $this->enter($this->owner);
        Livewire::test(EditBrand::class, ['record' => $this->brand->id])
            ->assertFormFieldHidden('nutritionist_id')
            ->set('data.nutritionist_id', $this->rand->id)
            ->call('save');
        $this->assertNull($this->brand->fresh()->nutritionist_id);
    }

    public function test_a_stopped_or_changed_account_gives_the_recipes_back_to_the_reviewers(): void
    {
        $this->link($this->rand);
        $dish = $this->dish('مجدرة');
        $this->app->terminate();
        $this->enter($this->user(Access::SUPER_ADMIN, 'مدير'));

        Livewire::test(EditUser::class, ['record' => $this->rand->id])->fillForm(['is_active' => false])->call('save')->assertHasNoFormErrors();
        $this->assertSame(['«مجدرة» من بيت المجدرة ينتظر اعتمادك'], $this->bell($this->reviewer));
        $this->assertFalse(User::findOrFail($this->rand->id)->can('approveNutrition', $dish));
        $this->assertNull(app(BrandNutritionist::class)->of($this->brand->fresh()));

        // Opened again: theirs again, the link was kept.
        Livewire::test(EditUser::class, ['record' => $this->rand->id])->fillForm(['is_active' => true])->call('save')->assertHasNoFormErrors();
        $this->assertCount(3, $this->bell($this->rand));
        $this->assertTrue(User::findOrFail($this->rand->id)->can('approveNutrition', $dish));

        // Another role: the link itself goes.
        Livewire::test(EditUser::class, ['record' => $this->rand->id])->fillForm(['role' => Access::REVIEWER])->call('save')->assertHasNoFormErrors();
        $this->assertNull($this->brand->fresh()->nutritionist_id);
    }

    public function test_a_deleted_nutritionist_leaves_the_recipes_to_the_reviewers(): void
    {
        $this->link($this->rand);
        $this->dish('مجدرة');
        $this->app->terminate();

        $this->rand->fresh()->delete();

        $this->assertNull($this->brand->fresh()->nutritionist_id);
        $this->assertSame(['«مجدرة» من بيت المجدرة ينتظر اعتمادك'], $this->bell($this->reviewer));
    }

    public function test_a_note_answered_after_the_link_reaches_the_new_nutritionist(): void
    {
        $product = $this->dish('مجدرة');
        $this->app->terminate();
        $note = app(ProductReviewNotes::class)->send($product, $this->reviewer, 'الزيت كتير');
        $this->link($this->rand);
        $this->assertCount(1, $this->bell($this->rand));

        $this->travel(1)->seconds();
        app(ProductReviewNotes::class)->resolve($note->fresh(), $this->owner);

        $this->assertSame('«مجدرة» من بيت المجدرة ينتظر اعتمادك', $this->bell($this->rand)[1]);
        $this->assertContains('عُدّلت: مجدرة', $this->bell($this->reviewer));
    }

    public function test_their_own_note_answered_tells_them_once(): void
    {
        $this->link($this->rand);
        $product = $this->dish('مجدرة');
        $this->app->terminate();
        $this->travel(1)->minutes();
        $this->approve($product, $this->rand);
        $note = app(ProductReviewNotes::class)->send($product, $this->rand, 'الزيت كتير');
        $this->travel(1)->minutes();
        ProductRecipeIngredient::first()->update(['amount' => 200]);
        $this->app->terminate();
        $before = count($this->bell($this->rand));

        app(ProductReviewNotes::class)->resolve($note->fresh(), $this->owner);
        $this->app->terminate();

        $this->assertSame(['عُدّلت: مجدرة'], array_slice($this->bell($this->rand), $before));
        $this->assertNotNull(DB::table('product_recipes')->where('product_id', $product->id)->value('review_requested_at'));
    }

    public function test_the_owner_sees_who_has_the_recipe_by_name(): void
    {
        $this->link($this->rand);
        $this->rand->nutritionistProfile()->forceCreate(['user_id' => $this->rand->id, 'display_name' => 'رند خليل', 'specialties' => []]);
        $product = $this->dish('مجدرة');

        $this->enter($this->owner);
        Livewire::test(EditProduct::class, ['record' => $product->id])->assertSee('عند أخصائي مطعمك: رند خليل')->assertDontSee('مراجع الوصفات');
        $this->get(RecipeAnalysis::getUrl().'?product='.$product->id)->assertOk()->assertSee('يعتمده أخصائي التغذية رند خليل');
    }
}
