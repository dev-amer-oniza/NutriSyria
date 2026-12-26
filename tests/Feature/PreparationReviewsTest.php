<?php

namespace Tests\Feature;

use App\Auth\Access;
use App\Enums\NutritionApprovalStatus as Status;
use App\Exceptions\RecipeNotApprovable;
use App\Filament\Clusters\Brands\Resources\Preparations\Pages\EditPreparation;
use App\Filament\Clusters\Brands\Resources\Preparations\PreparationResource;
use App\Filament\Clusters\Brands\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\PreparationReviews\Pages\EditPreparationReview;
use App\Filament\Resources\PreparationReviews\PreparationReviewResource;
use App\Filament\Resources\RecipeReviews\Pages\EditRecipeReview;
use App\Filament\Resources\RecipeReviews\Pages\ListRecipeReviews;
use App\Filament\Resources\RecipeReviews\RecipeReviewResource;
use App\Models\Brand;
use App\Models\DataSource;
use App\Models\FoodNutrientValue;
use App\Models\FoodSourceRecord;
use App\Models\Preparation;
use App\Models\PreparationIngredient;
use App\Models\Product;
use App\Models\ProductRecipe;
use App\Models\ProductRecipeIngredient;
use App\Models\User;
use App\Services\Brands\BrandNutritionist;
use App\Services\Nutrition\RecipeAnalysisService;
use App\Services\Site\MealCatalog;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Concerns\MealFixtures;
use Tests\TestCase;

/**
 * A preparation moves every meal it is in (the owner's decisions 9a 10a): its restaurant reads which
 * meals leave the menu before it saves, whoever approves them gets one notice and approves them
 * together, and a preparation they correct themselves leaves the approved meals approved.
 */
class PreparationReviewsTest extends TestCase
{
    use MealFixtures;
    use RefreshDatabase;

    private FoodSourceRecord $dates;

    private FoodSourceRecord $milk;

    private User $rand;

    private User $owner;

    /** كريمة تمر: 300 g of dates and 100 g of milk, 225 kcal per 100 g. */
    private Preparation $cream;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->setUpMeals();
        DataSource::create(['code' => 'internal_product_recipes', 'name' => 'recipes', 'type' => 'recipe', 'priority' => 0]);
        $this->dates = $this->ingredient('تمر');
        $this->milk = $this->ingredient('حليب');
        // Made-up test values per 100 g.
        foreach ([[$this->lentils, 100, 10, 1, 20], [$this->dates, 280, 2, 0, 75], [$this->milk, 60, 3, 3, 5]] as [$record, $kcal, $protein, $fat, $carbs]) {
            foreach (['energy_kcal' => $kcal, 'protein_g' => $protein, 'fat_g' => $fat, 'carbohydrate_g' => $carbs] as $code => $amount) {
                FoodNutrientValue::create(['food_source_record_id' => $record->id, 'nutrient_id' => $this->nutrients[$code]->id,
                    'amount_per_100g' => $amount, 'unit' => $this->nutrients[$code]->unit]);
            }
        }

        $this->rand = $this->user(Access::NUTRITIONIST, 'رند');
        $this->owner = $this->user(Access::BRAND_OWNER, 'أبو عبدو');
        $this->brand->managers()->attach($this->owner->id);
        app(BrandNutritionist::class)->assign($this->brand->fresh(), $this->rand->id);
        $this->cream = $this->preparation('كريمة تمر');
        DB::table('notifications')->delete();
    }

    private function user(string $role, string $name): User
    {
        $user = User::forceCreate(['name' => $name, 'email' => uniqid().'@example.com', 'password' => 'x-secret-1', 'is_active' => true, 'email_verified_at' => now()]);
        $user->assignRole($role);

        return $user;
    }

    private function preparation(string $name, ?Brand $brand = null): Preparation
    {
        $prep = Preparation::create(['brand_id' => ($brand ?? $this->brand)->id, 'name' => $name, 'allergens' => []]);
        foreach ([[$this->dates, 300], [$this->milk, 100]] as $i => [$record, $grams]) {
            PreparationIngredient::create(['preparation_id' => $prep->id, 'food_source_record_id' => $record->id,
                'measure_unit_id' => $this->grams->id, 'amount' => $grams, 'sort_order' => $i + 1]);
        }

        return $prep;
    }

    /** 100 g of lentils and 100 g of the preparation (or none), in 2 plates of 100 g: 162.5 kcal each. */
    private function dish(string $name, ?Preparation $with = null, ?Brand $brand = null): Product
    {
        $this->travel(5)->seconds();
        $product = Product::create(['brand_id' => ($brand ?? $this->brand)->id, 'name' => $name, 'allergens' => []]);
        $recipe = ProductRecipe::create(['product_id' => $product->id, 'servings' => 2, 'weight_after_cooking_g' => 200]);
        $line = ['product_recipe_id' => $recipe->id, 'measure_unit_id' => $this->grams->id, 'amount' => 100];
        ProductRecipeIngredient::create([...$line, 'food_source_record_id' => $this->lentils->id, 'sort_order' => 1]);
        if ($with) {
            ProductRecipeIngredient::create([...$line, 'preparation_id' => $with->id, 'sort_order' => 2]);
        }

        return $product;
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

    private function enter(User $user): User
    {
        $this->app->terminate();
        $user = User::findOrFail($user->id);
        $this->actingAs($user);
        Filament::setCurrentPanel('admin');

        return $user;
    }

    private function standing(Product $product): Status
    {
        return Status::of(Status::withApprovalData(Product::query())->findOrFail($product->id));
    }

    private function officialKcal(Product $product): float
    {
        return (float) FoodNutrientValue::query()->where('product_id', $product->id)->where('nutrient_id', $this->nutrients['energy_kcal']->id)->value('amount_per_100g');
    }

    /** @return Collection<int, array{title: string, body: string, url: string}> */
    private function bell(User $user): Collection
    {
        $this->app->terminate();

        return $user->notifications()->reorder()->orderBy('created_at')->get()->map(function ($notice) {
            $data = $notice->getAttribute('data');

            return ['title' => (string) $data['title'], 'body' => (string) $data['body'], 'url' => (string) ($data['actions'][0]['url'] ?? '')];
        })->values();
    }

    private function row(FoodSourceRecord $food): PreparationIngredient
    {
        return PreparationIngredient::query()->where('preparation_id', $this->cream->id)->where('food_source_record_id', $food->id)->sole();
    }

    private function typeDates(Testable $page, float $grams): Testable
    {
        return $page->set("data.ingredients.record-{$this->row($this->dates)->id}.amount", $grams);
    }

    private function ownersPage(): Testable
    {
        $this->enter($this->owner);

        return Livewire::test(EditPreparation::class, ['record' => $this->cream->getRouteKey()]);
    }

    private function approversPage(?User $user = null): Testable
    {
        $this->enter($user ?? $this->rand);

        return Livewire::test(EditPreparationReview::class, ['record' => $this->cream->getRouteKey()]);
    }

    /** @return list<int> the meals people see with official numbers */
    private function menu(): array
    {
        return collect(app(MealCatalog::class)->meals())->pluck('id')->sort()->values()->all();
    }

    // ---- the restaurant changes it

    public function test_its_restaurant_reads_which_meals_leave_the_menu_before_saving(): void
    {
        $parfait = $this->approved($this->dish('بارفيه', $this->cream));
        $cake = $this->approved($this->dish('كيك', $this->cream));
        $other = $this->approved($this->dish('شوربة'));

        $page = $this->ownersPage()->assertSee('وجبتين بالمنيو');
        $this->travel(5)->seconds();
        $this->typeDates($page, 500)->call('save')
            ->assertActionMounted('confirmChange')
            ->assertMountedActionModalSee(['وجبتين رح ينشالوا من المنيو', 'تمر من 300 غ لـ 500 غ', 'رند', 'بارفيه', 'كيك', 'احفظ التعديل', 'رجوع'])
            ->assertMountedActionModalDontSee('شوربة')
            ->assertNotNotified();

        // Asked, nothing of it saved: not the row, not the meals, no notice.
        $this->assertEqualsWithDelta(300, (float) $this->row($this->dates)->amount, 0.001);
        $this->assertSame([$parfait->id, $cake->id, $other->id], $this->menu());
        $this->assertCount(0, $this->bell($this->rand));

        $page->callMountedAction()->assertHasNoFormErrors()->assertNotified();
        $this->assertEqualsWithDelta(500, (float) $this->row($this->dates)->amount, 0.001);
        $this->assertSame([Status::Changed, Status::Changed, Status::Approved], array_map($this->standing(...), [$parfait, $cake, $other]));
        $this->assertSame([$other->id], $this->menu());
        $page->assertSee('عند أخصائي التغذية: رند');
    }

    public function test_one_meal_is_named_in_the_question_itself(): void
    {
        $this->approved($this->dish('بارفيه', $this->cream));
        $this->typeDates($this->ownersPage(), 500)->call('save')->assertMountedActionModalSee('«بارفيه» رح تنشال من المنيو');
    }

    public function test_going_back_saves_nothing_and_keeps_what_was_typed(): void
    {
        $parfait = $this->approved($this->dish('بارفيه', $this->cream));
        $page = $this->typeDates($this->ownersPage(), 500)->call('save')->assertActionMounted('confirmChange')
            ->call('unmountAction');

        $page->assertSet("data.ingredients.record-{$this->row($this->dates)->id}.amount", 500);
        $this->assertEqualsWithDelta(300, (float) $this->row($this->dates)->amount, 0.001);
        $this->assertSame(Status::Approved, $this->standing($parfait));
        $this->assertCount(0, $this->bell($this->rand));
    }

    public function test_a_row_added_and_one_removed_are_saved_once_after_the_question(): void
    {
        $this->approved($this->dish('بارفيه', $this->cream));
        $page = $this->ownersPage();
        $rows = $page->get('data.ingredients');
        unset($rows["record-{$this->row($this->milk)->id}"]);
        $rows['new-row'] = ['food_source_record_id' => $this->lentils->id, 'amount' => 50, 'measure_unit_id' => $this->grams->id, 'food_portion_id' => null];

        $this->travel(5)->seconds();
        $page->set('data.ingredients', $rows)->call('save')->assertActionMounted('confirmChange')
            ->assertMountedActionModalSee(['انضاف عدس', 'انشال حليب']);
        $this->assertSame(2, $this->cream->ingredients()->count());
        $page->callMountedAction()->assertHasNoFormErrors();

        $this->assertEqualsCanonicalizing([$this->dates->id, $this->lentils->id], $this->cream->ingredients()->pluck('food_source_record_id')->all());

        // The same page saved again, nothing typed: no third row, no question.
        $page->call('save')->assertActionNotMounted()->assertHasNoFormErrors();
        $this->assertSame(2, $this->cream->ingredients()->count());
    }

    public function test_only_the_recipe_asks_and_only_for_what_is_on_the_menu(): void
    {
        $parfait = $this->approved($this->dish('بارفيه', $this->cream));

        // Its name and note are beside the recipe.
        $this->ownersPage()->fillForm(['name' => 'كريمة التمر', 'note' => 'مي سخنة'])->call('save')->assertActionNotMounted()->assertNotified();
        $this->assertSame('كريمة التمر', $this->cream->fresh()->name);
        $this->assertSame(Status::Approved, $this->standing($parfait));

        // Hidden by its restaurant, the meal is on no menu to leave.
        $parfait->update(['is_active' => false]);
        $this->travel(5)->seconds();
        $this->typeDates($this->ownersPage(), 500)->call('save')->assertActionNotMounted()->assertNotified();
        $this->assertSame(Status::Changed, $this->standing($parfait));

        // Already waiting: no question either.
        $parfait->update(['is_active' => true]);
        $this->travel(5)->seconds();
        $this->typeDates($this->ownersPage(), 200)->call('save')->assertActionNotMounted();
        $this->assertEqualsWithDelta(200, (float) $this->row($this->dates)->amount, 0.001);
    }

    // ---- one notice, and the table opened on those meals

    public function test_whoever_approves_gets_one_notice_and_approves_them_together(): void
    {
        $parfait = $this->approved($this->dish('بارفيه', $this->cream));
        $cake = $this->approved($this->dish('كيك', $this->cream));
        $page = $this->ownersPage();
        $this->travel(5)->seconds();
        $this->typeDates($page, 500)->call('save')->callMountedAction();

        $notice = $this->bell($this->rand)->sole();
        $this->assertSame("تغيّر تحضير «كريمة تمر» عند {$this->brand->name}", $notice['title']);
        $this->assertStringContainsString('تمر من 300 غ لـ 500 غ', $notice['body']);
        $this->assertStringContainsString('أثّرت على وجبتين: بارفيه، كيك', $notice['body']);
        $this->assertSame(RecipeReviewResource::getUrl('index', ['preparation' => $this->cream->id]), $notice['url']);
        $this->assertCount(0, $this->bell($this->owner));

        $soup = $this->dish('شوربة');
        $this->enter($this->rand);
        $table = Livewire::withQueryParams(['preparation' => $this->cream->id])->test(ListRecipeReviews::class)
            ->assertCanSeeTableRecords([$parfait, $cake])->assertCanNotSeeTableRecords([$soup])
            ->assertSee('الوجبات اللي فيها «كريمة تمر»')->assertSee('تمر من 300')
            ->assertTableColumnStateSet('nutrient_energy_kcal', '171.67', $parfait)->assertSee('كانت 162.50')
            ->assertSee('اعتمد الكل (2)');
        $this->travel(5)->seconds();
        $table->call('approveShown')->assertNotified('اعتُمدت وجبتين وظهرت بالموقع')->assertDontSee('اعتمد الكل')->assertSee('كلها معتمدة.');

        $this->assertSame([Status::Approved, Status::Approved, Status::Awaiting], array_map($this->standing(...), [$parfait, $cake, $soup]));
        // (100 + 243.33) kcal in 200 g.
        $this->assertEqualsWithDelta(171.67, $this->officialKcal($parfait), 0.01);

        $table->call('showAllMeals')->assertCanSeeTableRecords([$parfait, $cake, $soup])->assertDontSee('الوجبات اللي فيها');
    }

    public function test_together_too_nobody_signs_numbers_that_changed_under_their_eyes(): void
    {
        $parfait = $this->dish('بارفيه', $this->cream);
        $this->enter($this->rand);
        $table = Livewire::withQueryParams(['preparation' => $this->cream->id])->test(ListRecipeReviews::class)->assertSee('اعتمد الكل (1)');

        $this->travel(5)->seconds();
        $this->row($this->dates)->update(['amount' => 500]);
        $table->call('approveShown')->assertNotified('ما اعتُمدت');
        $this->assertSame(Status::Awaiting, $this->standing($parfait));
        $table->call('approveShown');
        $this->assertSame(Status::Approved, $this->standing($parfait));
    }

    public function test_the_table_opens_on_no_preparation_of_another_restaurant(): void
    {
        $else = Brand::create(['name' => 'غيره']);
        $secret = $this->preparation('خلطة سرّية', $else);
        $theirs = $this->dish('سر', $secret, $else);
        $mine = $this->dish('شوربة');
        $this->enter($this->rand);

        Livewire::withQueryParams(['preparation' => $secret->id])->test(ListRecipeReviews::class)
            ->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$theirs])->assertDontSee('خلطة سرّية')
            // Without a preparation there is nothing to approve in one press.
            ->call('approveShown');
        $this->assertSame([Status::Awaiting, Status::Awaiting], array_map($this->standing(...), [$mine, $theirs]));
    }

    // ---- whoever approves corrects it

    public function test_a_preparation_they_correct_leaves_the_approved_meals_approved(): void
    {
        $parfait = $this->approved($this->dish('بارفيه', $this->cream));
        $cake = $this->approved($this->dish('كيك', $this->cream));
        $new = $this->dish('كرات', $this->cream);
        $this->app->terminate();
        DB::table('notifications')->delete();

        $page = $this->approversPage()->assertSee('بارفيه')->assertSee('كيك')->assertSee('كرات')->assertDontSee('صارت');
        $this->travel(5)->seconds();
        $this->typeDates($page, 500)->assertSee('كانت 162.50، صارت')->assertSee('171.67')
            ->call('save')->assertActionNotMounted()->assertHasNoFormErrors()->assertNotified('انحفظ التحضير');

        $this->assertSame([Status::Approved, Status::Approved, Status::Awaiting], array_map($this->standing(...), [$parfait, $cake, $new]));
        $this->assertEqualsWithDelta(171.67, $this->officialKcal($parfait), 0.01);
        $this->assertEqualsWithDelta(171.67, $this->officialKcal($cake), 0.01);
        $this->assertSame($this->rand->id, (int) $parfait->recipe->fresh()->nutrition_approved_by);
        $this->assertSame([$parfait->id, $cake->id], $this->menu());

        // Its restaurant hears once, of the preparation; they hear nothing of their own work.
        $notice = $this->bell($this->owner)->sole();
        $this->assertSame('أخصائيك عدّل تحضير «كريمة تمر»', $notice['title']);
        $this->assertStringContainsString('تمر من 300 غ لـ 500 غ', $notice['body']);
        $this->assertStringContainsString('بارفيه، كيك', $notice['body']);
        $this->assertStringNotContainsString('كرات', $notice['body']);
        $this->assertCount(0, $this->bell($this->rand));
    }

    public function test_a_correction_that_would_spoil_an_approved_meal_is_not_saved_at_all(): void
    {
        $parfait = $this->approved($this->dish('بارفيه', $this->cream));
        $cake = $this->approved($this->dish('كيك', $this->cream));

        // 400 g of dates and milk in 100 g: 100 g of it would hold more than 100 g.
        $page = $this->approversPage();
        $this->travel(5)->seconds();
        $page->set('data.weight_after_g', 100)->assertSee('ما بينحفظ هيك')
            ->call('save')->assertNotified('ما انحفظ');

        $this->assertNull($this->cream->fresh()->weight_after_g);
        foreach ([$parfait, $cake] as $meal) {
            $this->assertSame(Status::Approved, $this->standing($meal));
            $this->assertEqualsWithDelta(162.5, $this->officialKcal($meal), 0.01);
        }
        $this->assertCount(0, $this->bell($this->owner));
        $this->assertCount(0, $this->bell($this->rand));
    }

    public function test_saved_with_nothing_changed_nothing_is_said(): void
    {
        $parfait = $this->approved($this->dish('بارفيه', $this->cream));
        $at = $parfait->recipe->fresh()->nutrition_approved_at;
        $page = $this->approversPage();
        $this->travel(5)->seconds();
        $page->call('save')->assertHasNoFormErrors();

        $this->assertTrue($parfait->recipe->fresh()->nutrition_approved_at->eq($at));
        $this->assertCount(0, $this->bell($this->owner));
    }

    public function test_a_reviewer_may_correct_it_as_the_nutritionists_backup(): void
    {
        $parfait = $this->approved($this->dish('بارفيه', $this->cream));
        $page = $this->approversPage($this->user(Access::REVIEWER, 'مراجع'));
        $this->travel(5)->seconds();
        $this->typeDates($page, 500)->call('save')->assertNotified('انحفظ التحضير');

        $this->assertSame(Status::Approved, $this->standing($parfait));
        $this->assertSame('مراجع الوصفات عدّل تحضير «كريمة تمر»', $this->bell($this->owner)->sole()['title']);
    }

    public function test_one_changed_elsewhere_is_not_written_over(): void
    {
        $this->approved($this->dish('بارفيه', $this->cream));
        $owners = $this->ownersPage();
        $this->travel(5)->seconds();
        $this->row($this->milk)->update(['amount' => 150]);

        $this->typeDates($owners, 500)->call('save')->assertActionNotMounted()->assertNotified('ما انحفظ: التحضير تغيّر');
        $this->assertEqualsWithDelta(300, (float) $this->row($this->dates)->amount, 0.001);
    }

    public function test_it_opens_from_the_recipe_and_leads_back_to_it(): void
    {
        $parfait = $this->dish('بارفيه', $this->cream);
        $soup = $this->dish('شوربة');
        $this->enter($this->rand);
        $url = PreparationReviewResource::getUrl('edit', ['record' => $this->cream, 'meal' => $parfait->id]);

        Livewire::test(EditRecipeReview::class, ['record' => $parfait->getRouteKey()])
            ->assertSee('recipe-preparations')->assertSee('300')->assertSee($url);
        Livewire::test(EditRecipeReview::class, ['record' => $soup->getRouteKey()])->assertDontSee('recipe-preparations');

        $this->get($url)->assertOk()->assertSee('رجوع للوصفة')->assertSee(RecipeReviewResource::getUrl('edit', ['record' => $parfait]));
        $this->get(PreparationReviewResource::getUrl('edit', ['record' => $this->cream]))->assertOk()->assertSee('رجوع إلى اعتماد الوصفات');
    }

    public function test_nobody_else_opens_it(): void
    {
        $url = PreparationReviewResource::getUrl('edit', ['record' => $this->cream]);
        foreach ([$this->owner, $this->user(Access::NUTRITIONIST, 'أخصائي تاني'), $this->user(Access::SUPER_ADMIN, 'المدير')] as $user) {
            $this->enter($user);
            $this->assertFalse(PreparationReviewResource::canEdit($this->cream), $user->name);
            $this->assertNull(PreparationReviewResource::getEloquentQuery()->find($this->cream->id), $user->name);
        }
        $this->get($url)->assertNotFound();
    }

    public function test_they_correct_what_is_in_it_and_nothing_else(): void
    {
        $this->cream->update(['note' => 'سرّ البيت']);
        $this->approversPage()->assertDontSee('سرّ البيت')
            ->set('data.name', 'اسم تاني')->call('save');
        $this->assertSame('كريمة تمر', $this->cream->fresh()->name);

        $rand = $this->enter($this->rand);
        $this->assertTrue($rand->can('review', $this->cream));
        $this->assertFalse($rand->can('update', $this->cream));
        $this->assertFalse($rand->can('delete', $this->cream));
        $this->assertFalse(PreparationReviewResource::canDelete($this->cream));
        $this->assertFalse(PreparationReviewResource::canCreate());
        $this->assertFalse(PreparationResource::canEdit($this->cream));
    }

    public function test_the_page_costs_the_same_however_many_meals_it_moves(): void
    {
        $count = function (): int {
            $this->enter($this->rand);
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->get(PreparationReviewResource::getUrl('edit', ['record' => $this->cream]))->assertOk();
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $queries;
        };
        $this->dish('أولى', $this->cream);
        $count();
        $few = $count();
        foreach (range(1, 6) as $n) {
            $this->dish("وجبة {$n}", $this->cream);
        }
        $count();
        $this->assertSame($few, $count());
    }

    /** A plate of the preparation alone, 100 g of it, the preparation typed at 200 g: 242 g of macros in it. */
    private function impossibleDish(): Product
    {
        $this->cream->update(['weight_after_g' => 200]);
        $dish = $this->dish('كريمة لحالها', $this->cream);
        $dish->recipe->ingredients()->whereNotNull('food_source_record_id')->sole()->delete();
        $dish->recipe->update(['servings' => 1, 'weight_after_cooking_g' => 90]);

        return $dish;
    }

    public function test_an_impossible_number_names_the_preparation_that_brings_it(): void
    {
        $dish = $this->impossibleDish();
        $this->actingAs($this->rand);

        Livewire::test(EditRecipeReview::class, ['record' => $dish->id])
            ->assertSee('رقم مستحيل: كل 100 غ من تحضير «كريمة تمر» فيها 121 غ مغذيات.')->assertSee('الغلط بوزن التحضير')
            ->assertDontSee('راجع الوزن والعدد');
        Livewire::test(EditPreparationReview::class, ['record' => $this->cream->id])
            ->assertSee('مكوّناته فيها 242 غ مغذيات، فما بيصير يوزن 200 غ')
            ->fillForm(['weight_after_g' => 300])
            ->assertDontSee('فما بيصير يوزن');

        // A preparation that can be true leaves the mistake with the meal's own weight.
        $this->cream->update(['weight_after_g' => null]);
        $dish->recipe->update(['weight_after_cooking_g' => 50]);
        Livewire::test(EditRecipeReview::class, ['record' => $dish->id])
            ->assertSee('رقم مستحيل: 61 غ مغذيات بصحن وزنه 50 غ.')->assertSee('راجع الوزن والعدد بـ«الطبخة»');
    }

    /** The rest of the meal is light enough to hide it: the plate adds up, the preparation does not. */
    public function test_no_meal_is_approved_with_an_impossible_preparation_however_light_the_rest(): void
    {
        $before = $this->approved($this->dish('معتمدة من قبل', $this->cream));
        // Typed wrong before the rule: the approved meal keeps its approval and its place on the site.
        DB::table('preparations')->where('id', $this->cream->id)->update(['weight_after_g' => 200]);
        $dish = $this->dish('مع عدس', $this->cream);
        $why = 'رقم مستحيل: كل 100 غ من تحضير «كريمة تمر» فيها 121 غ مغذيات';
        $service = app(RecipeAnalysisService::class);

        $result = $service->analyze($dish->fresh());
        $this->assertLessThan($result->weightAfterCookingG, $result->macros());
        try {
            $service->approve($dish->fresh(), $result, $this->rand);
            $this->fail('It was approved.');
        } catch (RecipeNotApprovable $e) {
            $this->assertStringContainsString($why, $e->getMessage());
        }

        $this->enter($this->rand);
        // The table never breaks a line between a number and its unit.
        Livewire::test(ListRecipeReviews::class)->assertSee(preg_replace('/(?<=\d) /u', "\u{A0}", $why))
            ->callAction(TestAction::make('approve')->table($dish))->assertNotified('«مع عدس» ما بتنعتمد هلّق');
        $this->assertSame(Status::Awaiting, $this->standing($dish));
        $this->assertSame(Status::Approved, $this->standing($before));
        $this->assertSame([$before->id], $this->menu());

        // Corrected by whoever approves: the approved one is worked out again, the other can be approved.
        $page = $this->approversPage()->assertSee('ما بتنعتمد وجبة فيها هالتحضير قبل ما ينصلّح');
        $this->travel(5)->seconds();
        $page->set('data.weight_after_g', 400)->call('save')->assertNotified('انحفظ التحضير');
        $this->assertSame(Status::Approved, $this->standing($before));
        $this->approved($dish);
        $this->assertSame([$before->id, $dish->id], $this->menu());
    }

    public function test_the_owner_reads_the_impossible_weight_where_it_is_typed(): void
    {
        $dish = $this->impossibleDish();
        $this->actingAs($this->owner);

        Livewire::test(EditProduct::class, ['record' => $dish->id])
            ->assertSee('كل 100 غ من تحضير «كريمة تمر» فيها 121 غ مغذيات.')->assertSee('الغلط بوزن التحضير، صلّحه من «التحضيرات»');
        Livewire::test(EditPreparation::class, ['record' => $this->cream->id])->assertSee('فما بيصير يوزن 200 غ');
    }

    /** Filament draws no drag handle for a row alone: the cells are named, so nothing moves one place. */
    public function test_a_row_alone_keeps_every_field_in_its_own_place(): void
    {
        $two = $this->dish('طبقين', $this->cream);
        $one = $this->dish('لحالها');
        $this->actingAs($this->rand);
        $cells = function (Product $dish): array {
            $page = new \DOMDocument;
            @$page->loadHTML('<?xml encoding="utf-8">'.Livewire::test(EditRecipeReview::class, ['record' => $dish->id])->html());
            $row = (new \DOMXPath($page))->query('//div[contains(@class, "ns-recipe-rows")]//tbody/tr')->item(0);

            return array_map(fn (\DOMElement $cell) => $cell->getAttribute('class'), iterator_to_array((new \DOMXPath($page))->query('./td', $row)));
        };

        $named = ['ns-cell-food', 'ns-cell-amount', 'ns-cell-unit', 'fi-hidden', 'ns-cell-weight', 'ns-cell-top', ''];
        $this->assertSame($named, $cells($one));
        $this->assertSame(['', ...$named], $cells($two));
        $this->assertDoesNotMatchRegularExpression('/nth-(last-)?child/', (string) file_get_contents(resource_path('css/filament/admin/theme.css')));
    }
}
