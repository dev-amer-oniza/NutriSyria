<?php

namespace Tests\Feature;

use App\Auth\Access;
use App\Enums\NutritionApprovalStatus as Status;
use App\Enums\ServingUnit;
use App\Filament\Clusters\Brands\Resources\Preparations\Pages\EditPreparation;
use App\Filament\Clusters\Brands\Resources\Preparations\PreparationResource;
use App\Filament\Clusters\Brands\Resources\Products\Pages\CreateProduct;
use App\Filament\Clusters\Brands\Resources\Products\Pages\EditProduct;
use App\Filament\Clusters\Brands\Resources\Products\Pages\ViewProduct;
use App\Filament\Clusters\Brands\Resources\Products\ProductResource;
use App\Models\Brand;
use App\Models\DataSource;
use App\Models\FoodNutrientValue;
use App\Models\FoodSourceRecord;
use App\Models\Preparation;
use App\Models\PreparationIngredient;
use App\Models\Product;
use App\Models\ProductRecipe;
use App\Models\ProductRecipeIngredient;
use App\Models\Role;
use App\Models\User;
use App\Services\Nutrition\ProductReviewNotes;
use App\Services\Nutrition\RecipeAnalysisService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Concerns\MealFixtures;
use Tests\TestCase;

/**
 * A dish as its restaurant writes it, in the design of whoever approves it (the owner's decisions
 * 4a and 5a): where it stands, what each ingredient gives, then its parts one at a time.
 */
class ProductPageTest extends TestCase
{
    use MealFixtures;
    use RefreshDatabase;

    private FoodSourceRecord $oil;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->setUpMeals();
        DataSource::create(['code' => 'internal_product_recipes', 'name' => 'recipes', 'type' => 'recipe', 'priority' => 0]);
        $this->oil = $this->ingredient('زيت');
        $this->values($this->lentils, ['energy_kcal' => 100, 'protein_g' => 10, 'fat_g' => 1, 'carbohydrate_g' => 20]);
        $this->values($this->oil, ['energy_kcal' => 900, 'protein_g' => 0, 'fat_g' => 100, 'carbohydrate_g' => 0]);

        $this->owner = $this->user(Access::BRAND_OWNER, 'أبو عبدو');
        $this->brand->managers()->attach($this->owner->id);
        $this->enter($this->owner);
    }

    /** @param  array<string, float>  $values */
    private function values(FoodSourceRecord $record, array $values): void
    {
        foreach ($values as $code => $amount) {
            FoodNutrientValue::create(['food_source_record_id' => $record->id, 'nutrient_id' => $this->nutrients[$code]->id,
                'amount_per_100g' => $amount, 'unit' => $this->nutrients[$code]->unit]);
        }
    }

    private function user(string $role, string $name): User
    {
        $user = User::forceCreate(['name' => $name, 'email' => uniqid().'@example.com', 'password' => 'x-secret-1', 'is_active' => true, 'email_verified_at' => now()]);
        $user->assignRole($role);

        return $user;
    }

    private function enter(User $user): void
    {
        $this->actingAs($user->fresh());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    /** 400 g of lentils and 20 g of oil, 500 g cooked, in 5 boxes: 100 g and 116 kcal each. */
    private function dish(string $name = 'مجدرة', ?float $weight = 500): Product
    {
        $product = Product::create(['brand_id' => $this->brand->id, 'name' => $name, 'is_active' => true, 'allergens' => []]);
        $recipe = ProductRecipe::create(['product_id' => $product->id, 'servings' => 5, 'serving_unit' => ServingUnit::Box, 'weight_after_cooking_g' => $weight]);
        $this->line($recipe, ['food_source_record_id' => $this->lentils->id, 'amount' => 400]);
        $this->line($recipe, ['food_source_record_id' => $this->oil->id, 'amount' => 20]);

        return $product->fresh();
    }

    /** @param  array<string, mixed>  $line */
    private function line(ProductRecipe $recipe, array $line): void
    {
        ProductRecipeIngredient::create(['product_recipe_id' => $recipe->id, 'measure_unit_id' => $this->grams->id, 'sort_order' => $recipe->ingredients()->count(), ...$line]);
    }

    /** 100 g of lentils and 100 g of oil in 200 g. */
    private function preparation(Brand $brand, string $name): Preparation
    {
        $preparation = Preparation::create(['brand_id' => $brand->id, 'name' => $name]);
        foreach ([$this->lentils, $this->oil] as $n => $record) {
            PreparationIngredient::create(['preparation_id' => $preparation->id, 'food_source_record_id' => $record->id, 'measure_unit_id' => $this->grams->id, 'amount' => 100, 'sort_order' => $n]);
        }

        return $preparation;
    }

    private function standing(Product $product): Status
    {
        return Status::of(Status::withApprovalData(Product::query())->findOrFail($product->id));
    }

    private function text(Testable $page, string $class): string
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$page->html());
        $found = (new \DOMXPath($dom))->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' {$class} ')]");

        return trim((string) preg_replace('/[\s\x{A0}]+/u', ' ', (string) $found->item(0)?->textContent));
    }

    public function test_the_page_reads_from_the_name_to_the_numbers_to_its_parts(): void
    {
        $product = $this->dish();
        $product->update(['price' => 1250, 'category_id' => $this->brand->categories()->create(['name' => 'أطباق رئيسية'])->id]);

        $page = Livewire::test(EditProduct::class, ['record' => $product->id])
            ->assertSee('أطباق رئيسية · 1,250 ل.س للعلبة')
            ->assertSeeInOrder(['عند المراجع', 'كل مكوّن شو فيه؟', 'الطبق والسعر', 'الوصفة', 'الطبخة', 'ملاحظات المراجعة'])
            // 4a: the numbers are on the page itself, so no button leads to them elsewhere.
            ->assertDontSee('تحليل الوصفة')
            ->assertDontSee('حفظ واعتمد');

        // A box: 80 g of lentils and 4 g of oil.
        $rows = $this->text($page, 'ns-breakdown');
        $this->assertStringContainsString('لعلبة واحدة (100 غ)', $rows);
        $this->assertStringContainsString('80.00 8.00 16.00 0.80', $rows);
        $this->assertStringContainsString('116.00 8.00 16.00 4.80', $rows);
        $this->assertStringContainsString('116.00 سعرة', $this->text($page, 'ns-totals'));
    }

    public function test_the_numbers_follow_what_is_typed_and_one_button_saves_every_part(): void
    {
        $product = $this->dish();
        $page = Livewire::test(EditProduct::class, ['record' => $product->id]);
        $oil = array_keys($page->get('data.recipe.ingredients'))[1];

        // 40 g of oil in the pot: 8 g and 72 kcal in each box.
        $page->set("data.recipe.ingredients.{$oil}.amount", 40);
        $this->assertStringContainsString('152.00 سعرة', $this->text($page, 'ns-totals'));

        $page->fillForm(['name' => 'مجدرة بالزيت', 'price' => '٣٥٠', 'recipe.servings' => 4])->call('save')->assertHasNoFormErrors();
        $product->refresh();
        $this->assertSame(['مجدرة بالزيت', 350, 4.0], [$product->name, $product->price, (float) $product->recipe->servings]);
        $this->assertSame([400.0, 40.0], $product->recipe->ingredients()->orderBy('sort_order')->pluck('amount')->map(fn ($g) => (float) $g)->all());
        $this->assertSame(1, ProductRecipe::where('product_id', $product->id)->count());
    }

    /** The name and the picture are not the recipe: a dish on the site stays there (the owner's rule). */
    public function test_an_approved_dish_stays_approved_when_only_what_the_customer_reads_changes(): void
    {
        $product = $this->dish();
        $this->travel(1)->minutes();
        $service = app(RecipeAnalysisService::class);
        $service->approve($product->fresh(), $service->analyze($product->fresh()), $this->user(Access::REVIEWER, 'هند'));
        $this->travel(1)->minutes();

        $page = Livewire::test(EditProduct::class, ['record' => $product->id])->assertSee('معتمد وظاهر للناس.')->assertSee('اعتمدها هند بتاريخ');
        $page->fillForm(['name' => 'مجدرة البيت', 'price' => '400'])->call('save')->assertHasNoFormErrors();
        $this->assertSame(Status::Approved, $this->standing($product));

        $page->fillForm(['recipe.servings' => 4])->call('save')->assertHasNoFormErrors()
            ->assertSee('تغيّرت الوصفة، فرجعت للمراجع.');
        $this->assertSame(Status::Changed, $this->standing($product));
        $this->assertStringContainsString('كانت 116.00', $this->text($page, 'ns-breakdown'));
    }

    public function test_a_new_dish_is_told_what_it_lacks_only_once_it_is_begun(): void
    {
        $page = Livewire::test(CreateProduct::class)->assertSee('ابدأ بالطبق.')->assertDontSee('ناقصة');
        $this->assertSame('', $this->text($page, 'ns-totals'));

        $row = array_key_first($page->get('data.recipe.ingredients'));
        $page->set("data.recipe.ingredients.{$row}.food_source_record_id", $this->lentils->id)->assertSee('ناقصة')
            ->set("data.recipe.ingredients.{$row}.measure_unit_id", $this->grams->id)
            ->set("data.recipe.ingredients.{$row}.amount", 200);
        $this->assertStringContainsString('ناقصة: الوزن النهائي للوصفة', $this->text($page, 'ns-totals'));

        $page->fillForm(['name' => 'شوربة', 'recipe.weight_after_cooking_g' => 600, 'recipe.servings' => 2])->call('create')->assertHasNoFormErrors();
        $product = Product::where('name', 'شوربة')->sole();
        $this->assertSame([$this->brand->id, 1, 2.0], [$product->brand_id, $product->recipe->ingredients()->count(), (float) $product->recipe->servings]);
        $this->assertSame(Status::Awaiting, $this->standing($product));
    }

    /** A dish saved by its name alone: what is sold and how many still start from an answer. */
    public function test_a_dish_without_a_recipe_opens_ready_to_be_written(): void
    {
        $product = Product::create(['brand_id' => $this->brand->id, 'name' => 'بلا وصفة']);

        Livewire::test(EditProduct::class, ['record' => $product->id])
            ->assertSee('باقي الوصفة.')
            // The field and what is said to be missing carry one name (the owner's words).
            ->assertSee('الوزن النهائي للوصفة (غرام)')->assertSee('وزن الوصفة كاملة بعد الانتهاء من تحضيرها.')
            ->assertFormSet(['recipe.serving_unit' => ServingUnit::Plate->value, 'recipe.servings' => 1])
            ->fillForm(['name' => 'لسا بلا وصفة'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('لسا بلا وصفة', $product->fresh()->name);
    }

    public function test_a_note_that_waits_is_the_part_open_and_the_impossible_says_where(): void
    {
        $product = $this->dish();
        $reviewer = $this->user(Access::REVIEWER, 'هند');
        app(ProductReviewNotes::class)->send($product, $reviewer, 'الزيت قليل، تأكد منه');

        $this->enter($this->owner);
        Livewire::test(EditProduct::class, ['record' => $product->id])->assertSee('مطلوب منك تعديل.')
            ->assertSeeInOrder(['الزيت قليل، تأكد منه', 'تم التعديل']);

        // 420 g in the pot cannot weigh 50 g after it.
        $product->recipe->update(['weight_after_cooking_g' => 50]);
        Livewire::test(EditProduct::class, ['record' => $product->id])->assertSee('رقم مستحيل')->assertSee('راجع الوزن والعدد بـ«الطبخة».');
    }

    /** The preparation is corrected on its own page, and that page leads back to this dish. */
    public function test_a_preparation_is_opened_from_the_dish_and_leads_back_to_it(): void
    {
        $product = $this->dish();
        $sauce = $this->preparation($this->brand, 'صوص');
        $this->line($product->recipe, ['preparation_id' => $sauce->id, 'amount' => 20]);
        $here = ProductResource::getUrl('edit', ['record' => $product]);
        $there = PreparationResource::getUrl('edit', ['record' => $sauce->id, 'return' => $here]);

        Livewire::test(EditProduct::class, ['record' => $product->id])->assertSeeHtml(e($there));
        $this->get($there)->assertOk()->assertSee('رجوع للمنتج')->assertSee($here);

        // Only a product page of this panel: a crafted link leads to the list like any other.
        foreach (['https://evil.example/admin/brands/products/1/edit', $here.'?x=https://evil.example', "{$here}\n", 'javascript:alert(1)'] as $crafted) {
            Livewire::withQueryParams(['return' => $crafted])->test(EditPreparation::class, ['record' => $sauce->id])
                ->assertSet('returnTo', null)->assertDontSee('evil.example');
        }
    }

    /** Another restaurant's preparation, forced into this one's recipe, shows nothing of what is in it. */
    public function test_another_restaurants_preparation_shows_nothing_here(): void
    {
        $theirs = $this->preparation(Brand::create(['name' => 'غيره', 'is_active' => true]), 'خلطة سرية');
        $product = $this->dish();
        $this->line($product->recipe, ['preparation_id' => $theirs->id, 'amount' => 20]);

        $page = Livewire::test(EditProduct::class, ['record' => $product->id])->assertDontSee('خلطة سرية');
        $this->assertSame([], array_keys($page->instance()->made()));
    }

    /** Whoever sees every product without changing any reads the same page, and changes nothing on it. */
    public function test_a_reader_sees_the_same_numbers_and_cannot_write(): void
    {
        $product = $this->dish();
        Role::create(['name' => 'custom-reader', 'guard_name' => 'web', 'label' => 'قارئ'])->givePermissionTo(Access::PRODUCTS_VIEW_ALL);
        $this->enter($this->user('custom-reader', 'هند'));

        $page = Livewire::test(ViewProduct::class, ['record' => $product->id])->assertSee('كل مكوّن شو فيه؟');
        $this->assertStringContainsString('116.00', $this->text($page, 'ns-breakdown'));
        Livewire::test(EditProduct::class, ['record' => $product->id])->assertForbidden();
    }

    /** However long the recipe: its foods, units, portions and values are each read once. */
    public function test_a_longer_recipe_costs_the_page_no_more_queries(): void
    {
        $queries = function (Product $product): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            Livewire::test(EditProduct::class, ['record' => $product->id])->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $long = $this->dish('طويلة');
        foreach (range(1, 10) as $n) {
            $record = $this->ingredient("مكوّن {$n}");
            $this->values($record, ['energy_kcal' => 10 * $n, 'protein_g' => 1, 'fat_g' => 1, 'carbohydrate_g' => 1]);
            $this->line($long->recipe, ['food_source_record_id' => $record->id, 'amount' => 5]);
        }
        $short = $this->dish('قصيرة');
        $queries($short); // what is kept a while (the nutrients) is read before counting

        $few = $queries($short);
        $this->assertLessThanOrEqual($few, $queries($long));
        $this->assertLessThan(70, $few);
    }
}
