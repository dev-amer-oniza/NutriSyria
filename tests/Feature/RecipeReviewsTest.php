<?php

namespace Tests\Feature;

use App\Auth\Access;
use App\Enums\NutritionApprovalStatus as Status;
use App\Filament\Clusters\Brands\Pages\RecipeAnalysis;
use App\Filament\Clusters\Brands\Resources\Products\Pages\CreateProduct;
use App\Filament\Clusters\Brands\Resources\Products\Pages\EditProduct;
use App\Filament\Clusters\Brands\Resources\Products\Pages\ListProducts;
use App\Filament\Clusters\Kitchen\Resources\Dishes\Pages\EditKitchenDish;
use App\Filament\Resources\RecipeReviews\Pages\EditRecipeReview;
use App\Filament\Resources\RecipeReviews\Pages\ListRecipeReviews;
use App\Filament\Resources\RecipeReviews\RecipeReviewResource;
use App\Models\Brand;
use App\Models\DataSource;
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
use App\Services\Nutrition\ProductReviewNotes;
use App\Services\Nutrition\RecipeAnalysisService;
use App\Services\Nutrition\RecipeReviews;
use App\Services\Site\MealCatalog;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\MealFixtures;
use Tests\TestCase;

/**
 * «اعتماد الوصفات» (the owner's decisions 5a–12a): a table with the numbers of what is sold and one
 * press to approve, the recipe behind each row, and the owner's rule: an approved recipe edited by
 * whoever approves it stays approved, with its new numbers, or is not saved at all.
 */
class RecipeReviewsTest extends TestCase
{
    use MealFixtures;
    use RefreshDatabase;

    private FoodSourceRecord $oil;

    private User $rand;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->setUpMeals();
        DataSource::create(['code' => 'internal_product_recipes', 'name' => 'recipes', 'type' => 'recipe', 'priority' => 0]);
        $this->oil = $this->ingredient('زيت');
        // The oil's fibre is not known to its source.
        $this->values($this->lentils, ['energy_kcal' => 100, 'protein_g' => 10, 'fat_g' => 1, 'carbohydrate_g' => 20, 'fiber_g' => 8, 'sodium_mg' => 5]);
        $this->values($this->oil, ['energy_kcal' => 900, 'protein_g' => 0, 'fat_g' => 100, 'carbohydrate_g' => 0, 'sodium_mg' => 0]);

        $this->rand = $this->user(Access::NUTRITIONIST, 'رند');
        $this->owner = $this->user(Access::BRAND_OWNER, 'أبو عبدو');
        $this->brand->managers()->attach($this->owner->id);
        app(BrandNutritionist::class)->assign($this->brand->fresh(), $this->rand->id);
        DB::table('notifications')->delete();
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

    /** 400 g of lentils and 20 g of oil, 500 g cooked, in 5 bags: 100 g and 116 kcal each. */
    private function dish(string $name, array $recipe = [], ?Brand $brand = null): Product
    {
        $this->travel(5)->seconds();
        $product = Product::create(['brand_id' => ($brand ?? $this->brand)->id, 'name' => $name, 'allergens' => []]);
        $row = ProductRecipe::create([...['product_id' => $product->id, 'servings' => 5, 'serving_unit' => 'bag', 'weight_after_cooking_g' => 500], ...$recipe]);
        foreach ([[$this->lentils, 400], [$this->oil, 20]] as $i => [$record, $grams]) {
            ProductRecipeIngredient::create(['product_recipe_id' => $row->id, 'food_source_record_id' => $record->id,
                'measure_unit_id' => $this->grams->id, 'amount' => $grams, 'sort_order' => $i + 1]);
        }

        return $product;
    }

    private function approvedDish(string $name, array $recipe = [], ?Brand $brand = null): Product
    {
        $product = $this->dish($name, $recipe, $brand);
        $this->travel(5)->seconds();
        $service = app(RecipeAnalysisService::class);
        $service->approve($product->fresh(), $service->analyze($product->fresh()), $this->rand);
        $this->travel(5)->seconds();
        DB::table('notifications')->delete();

        return $product;
    }

    private function setOil(Product $product, float $grams): void
    {
        $this->travel(5)->seconds();
        ProductRecipeIngredient::query()->where('product_recipe_id', $product->recipe()->value('id'))
            ->where('food_source_record_id', $this->oil->id)->sole()->update(['amount' => $grams]);
    }

    /** As the table writes it: a number and its unit on one line. */
    private function kept(string $text): string
    {
        return (string) preg_replace('/(?<=\d) (?=\S)/u', "\u{A0}", $text);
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

    private function officialKcal(Product $product): ?float
    {
        $value = FoodNutrientValue::query()->where('product_id', $product->id)->where('nutrient_id', $this->nutrients['energy_kcal']->id)->value('amount_per_100g');

        return $value === null ? null : (float) $value;
    }

    /** @return Collection<int, array{string, string}> the person's bell, title and body, oldest first */
    private function bell(User $user): Collection
    {
        $this->app->terminate();

        return $user->notifications()->reorder()->orderBy('created_at')->get()
            ->map(fn ($notice) => [(string) $notice->getAttribute('data')['title'], (string) $notice->getAttribute('data')['body']])->values();
    }

    /** The recipe's page with the oil's amount typed anew. */
    private function typeOil(Testable $page, Product $product, float $grams): Testable
    {
        $line = ProductRecipeIngredient::query()->where('product_recipe_id', $product->recipe()->value('id'))->where('food_source_record_id', $this->oil->id)->value('id');

        return $page->set("data.recipe.ingredients.record-{$line}.amount", $grams);
    }

    // ---- the engine under it

    public function test_many_recipes_are_worked_out_exactly_like_one_and_cost_the_same_queries(): void
    {
        $cream = Preparation::create(['brand_id' => $this->brand->id, 'name' => 'كريمة', 'weight_after_g' => 200]);
        PreparationIngredient::create(['preparation_id' => $cream->id, 'food_source_record_id' => $this->oil->id, 'measure_unit_id' => $this->grams->id, 'amount' => 50, 'sort_order' => 1]);
        $cup = MeasureUnit::create(['code' => 'cup', 'name_ar' => 'كوب', 'dimension' => 'household']);
        $plain = $this->dish('أ');
        $withCream = $this->dish('ب', ['servings' => 2]);
        ProductRecipeIngredient::create(['product_recipe_id' => $withCream->recipe->id, 'preparation_id' => $cream->id, 'measure_unit_id' => $this->grams->id, 'amount' => 100, 'sort_order' => 3]);
        $noCup = $this->dish('ج', ['weight_after_cooking_g' => null]);
        ProductRecipeIngredient::create(['product_recipe_id' => $noCup->recipe->id, 'food_source_record_id' => $this->lentils->id, 'measure_unit_id' => $cup->id, 'amount' => 1, 'sort_order' => 3]);
        $empty = Product::create(['brand_id' => $this->brand->id, 'name' => 'د', 'allergens' => []]);
        ProductRecipe::create(['product_id' => $empty->id, 'servings' => 1]);

        $service = app(RecipeAnalysisService::class);
        $all = Product::query()->whereKey([$plain->id, $withCream->id, $noCup->id, $empty->id])->get();
        $many = $service->analyzeMany($all);

        $this->assertSame([$plain->id, $withCream->id, $noCup->id], array_keys($many));
        foreach ([$plain, $withCream, $noCup] as $product) {
            $this->assertEquals($service->analyze($product->fresh())->toArray(), $many[$product->id]->toArray(), $product->name);
        }
        $this->assertSame([[], [], ['وزن «عدس»', 'وزن الطبخة بعد الطبخ'], ['المكوّنات']], array_values($service->missingMany($all)));

        $count = function (\Closure $run): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $run();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $reviews = fn () => app(RecipeReviews::class)->of(Status::withApprovalData(Product::query())->get());
        $reviews();
        $few = $count($reviews);
        foreach (range(1, 12) as $n) {
            $this->dish("طبق {$n}");
        }
        $reviews(); // the nutrients' own list is kept a minute, and time moved
        $this->assertSame($few, $count($reviews));
    }

    public function test_a_number_that_cannot_be_true_is_never_approved(): void
    {
        // 400 g of lentils and 20 g of oil hold 144 g of macros: a bag of 20 g cannot hold 28.8.
        $product = $this->dish('كرات', ['weight_after_cooking_g' => 100]);
        $service = app(RecipeAnalysisService::class);

        $review = app(RecipeReviews::class)->one($product);
        $this->assertSame('رقم مستحيل: 29 غ مغذيات بكيس وزنه 20 غ', $review->blocker());
        $this->assertFalse($review->approvable());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('رقم مستحيل');
        $service->approve($product->fresh(), $service->analyze($product->fresh()), $this->rand);
    }

    public function test_pure_oil_is_all_fat_and_still_possible(): void
    {
        $product = Product::create(['brand_id' => $this->brand->id, 'name' => 'زيت معبّأ', 'allergens' => []]);
        $recipe = ProductRecipe::create(['product_id' => $product->id, 'servings' => 1, 'weight_after_cooking_g' => 500, 'serving_unit' => 'box']);
        ProductRecipeIngredient::create(['product_recipe_id' => $recipe->id, 'food_source_record_id' => $this->oil->id, 'measure_unit_id' => $this->grams->id, 'amount' => 500, 'sort_order' => 1]);

        $this->assertNull(app(RecipeReviews::class)->one($product)->blocker());
    }

    // ---- the table

    public function test_the_table_shows_the_numbers_of_what_is_sold(): void
    {
        $product = $this->dish('كرات العدس');
        $this->enter($this->rand);

        Livewire::test(ListRecipeReviews::class)
            ->assertCanSeeTableRecords([$product])
            ->assertSee('كيس 100 غ')
            // What is in it is on its own page, and one client's name would repeat on every row.
            ->assertDontSee($this->kept('عدس 400 غ'))
            ->assertDontSeeHtml('>'.$this->brand->name.'</p>')
            ->assertSee("بانتظارك\u{A0}1")
            ->assertTableColumnStateSet('nutrient_energy_kcal', '116.00', $product)
            ->assertTableColumnStateSet('nutrient_protein_g', '8.00', $product)
            ->assertTableColumnStateSet('nutrient_carbohydrate_g', '16.00', $product)
            ->assertTableColumnStateSet('nutrient_fat_g', '4.80', $product)
            // The oil's fibre is not known: at least what the lentils bring.
            ->assertTableColumnStateSet('nutrient_fiber_g', '6.40+', $product)
            ->assertTableColumnStateSet('nutrient_sodium_mg', '4.00', $product)
            ->assertTableColumnStateSet('nutrient_iron_mg', '—', $product);
    }

    /** Every row the same two, whatever stands on it, and only one's own clients' meals. */
    public function test_every_row_has_the_same_two_buttons(): void
    {
        $unfinished = $this->dish('ناقص', ['weight_after_cooking_g' => null]);
        $approved = $this->approvedDish('معتمد');
        $changed = $this->approvedDish('متغيّر');
        $this->setOil($changed, 40);
        $noted = $this->dish('عليه ملاحظة');
        app(ProductReviewNotes::class)->send($noted, $this->rand, 'الزيت كتير عالحبة');
        $theirs = $this->dish('طبق غيرهم', [], Brand::create(['name' => 'مطعم تاني']));
        $this->enter($this->rand);

        $page = Livewire::test(ListRecipeReviews::class);
        foreach ([$this->dish('ينتظر'), $unfinished, $changed, $noted] as $product) {
            $page->assertActionVisible(TestAction::make('approve')->table($product))->assertActionHidden(TestAction::make('approved')->table($product));
        }
        $page->assertActionHidden(TestAction::make('approve')->table($approved))
            ->assertActionVisible(TestAction::make('approved')->table($approved))->assertActionDisabled(TestAction::make('approved')->table($approved));
        foreach ([$unfinished, $approved, $changed, $noted] as $product) {
            $page->assertActionHasUrl(TestAction::make('recipe')->table($product), RecipeReviewResource::getUrl('edit', ['record' => $product]));
        }
        $this->assertNull(RecipeReviewResource::getEloquentQuery()->find($theirs->id));
    }

    /** The owner's decision 1a: it stays there in grey, says what is wrong, and approves nothing. */
    public function test_a_grey_approve_says_why_and_never_approves(): void
    {
        $unweighed = $this->dish('بلا وزن', ['weight_after_cooking_g' => null]);
        $noted = $this->dish('عليها ملاحظة');
        app(ProductReviewNotes::class)->send($noted, $this->rand, 'الزيت كتير؟');
        $this->enter($this->rand);

        $table = Livewire::test(ListRecipeReviews::class);
        foreach ([$unweighed, $noted] as $product) {
            $table->callAction(TestAction::make('approve')->table($product))->assertNotified("«{$product->name}» ما بتنعتمد هلّق");
        }
        $this->assertStringContainsString('ناقصة: وزن الطبخة بعد الطبخ. افتح «الوصفة»', (string) app(RecipeReviews::class)->one($unweighed)->refusal());
        $this->assertStringContainsString('ملاحظة مفتوحة عند المطعم', (string) app(RecipeReviews::class)->one($noted)->refusal());
        $this->assertSame([Status::Awaiting, Status::ChangesRequested], array_map($this->standing(...), [$unweighed, $noted]));

        // Completed by its restaurant while the button was still grey: they have not seen its numbers.
        $this->travel(5)->seconds();
        $unweighed->recipe->update(['weight_after_cooking_g' => 500]);
        $table->callAction(TestAction::make('approve')->table($unweighed))->assertNotified('ما اعتُمدت');
        $this->assertSame(Status::Awaiting, $this->standing($unweighed));
        $table->callAction(TestAction::make('approve')->table($unweighed))->assertNotified('اعتُمدت «بلا وزن» وظهرت بالموقع');
    }

    // ---- «كل مكوّن شو فيه؟»

    /** @return list<string> each row of the breakdown as it reads */
    private function given(Testable $page): array
    {
        $html = new \DOMDocument;
        @$html->loadHTML('<?xml encoding="utf-8">'.$page->html());
        $rows = (new \DOMXPath($html))->query('//*[contains(@class, "ns-breakdown__scroll")]//tr');

        return array_map(fn (\DOMNode $row) => trim((string) preg_replace('/\s+/u', ' ', $row->textContent)), iterator_to_array($rows));
    }

    public function test_the_recipe_page_tells_what_each_ingredient_gives(): void
    {
        $cream = Preparation::create(['brand_id' => $this->brand->id, 'name' => 'كريمة', 'note' => 'سرّ المطعم', 'weight_after_g' => 40]);
        PreparationIngredient::create(['preparation_id' => $cream->id, 'food_source_record_id' => $this->lentils->id, 'measure_unit_id' => $this->grams->id, 'amount' => 50, 'sort_order' => 1]);
        PreparationIngredient::create(['preparation_id' => $cream->id, 'food_source_record_id' => $this->oil->id, 'measure_unit_id' => $this->grams->id, 'amount' => 10, 'sort_order' => 2]);
        $product = $this->dish('كرات العدس');
        ProductRecipeIngredient::create(['product_recipe_id' => $product->recipe->id, 'preparation_id' => $cream->id, 'measure_unit_id' => $this->grams->id,
            'amount' => 40, 'is_added_after_cooking' => true, 'sort_order' => 3]);
        $this->enter($this->rand);

        $page = Livewire::test(EditRecipeReview::class, ['record' => $product->id])
            ->assertSee('لكيس واحد (100 غ)')->assertDontSee('سرّ المطعم')->assertDontSee('من وين الأرقام؟')->assertDontSee('بيعدّلهن صاحب المطعم');
        // Of one bag, a fifth of the pot: calories, protein, carbs, fat, fibre; what no source gives is «؟», not 0.
        $unknown = '؟مو معروفة';
        $rest = "{$unknown} {$unknown} 4.00 {$unknown} {$unknown}";
        $this->assertSame([
            "عدس 80 غ · SR Legacy 80.00 8.00 16.00 0.80 6.40 {$rest}",
            "زيت 4 غ · SR Legacy 36.00 0.00 0.00 4.00 {$unknown} {$unknown} {$unknown} 0.00 {$unknown} {$unknown}",
            "كريمة على الوجه 8 غ · تحضير خاص · من 12 غ مكوّنات 28.00 1.00 2.00 2.10 0.80+ {$unknown} {$unknown} 0.50 {$unknown} {$unknown}",
            "عدس 10 غ · SR Legacy 10.00 1.00 2.00 0.10 0.80 {$unknown} {$unknown} 0.50 {$unknown} {$unknown}",
            "زيت 2 غ · SR Legacy 18.00 0.00 0.00 2.00 {$unknown} {$unknown} {$unknown} 0.00 {$unknown} {$unknown}",
            'المجموعكيس واحد 144.00 9.00 18.00 6.90 7.20+ — — 4.50 — —',
        ], array_slice($this->given($page), 1));

        // It moves with what is typed, before any save, and the bar beside the buttons with it.
        $rows = array_keys($page->get('data.recipe.ingredients'));
        $page->set("data.recipe.ingredients.{$rows[1]}.amount", 40);
        $this->assertStringContainsString('المجموعكيس واحد 180.00', $this->given($page)[6]);
        $this->assertMatchesRegularExpression('/ns-totals.*180\.00/su', $page->html());
        $this->assertEqualsWithDelta(20, (float) $product->recipe->ingredients()->where('food_source_record_id', $this->oil->id)->value('amount'), 0.001);
    }

    public function test_a_changed_recipe_shows_what_it_was_beside_its_total(): void
    {
        $product = $this->approvedDish('كرات العدس');
        $this->enter($this->rand);
        $this->assertStringNotContainsString('كانت', implode($this->given(Livewire::test(EditRecipeReview::class, ['record' => $product->id]))));

        $this->setOil($product, 40);
        $this->assertStringContainsString('152.00 كانت 116.00', implode($this->given(Livewire::test(EditRecipeReview::class, ['record' => $product->id]))));
    }

    /** However long the recipe: its foods, units, portions and values are each read once. */
    public function test_a_longer_recipe_costs_the_page_no_more_queries(): void
    {
        $queries = function (Product $product): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            Livewire::test(EditRecipeReview::class, ['record' => $product->id])->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $long = $this->dish('طويلة');
        foreach (range(1, 10) as $n) {
            $record = $this->ingredient("مكوّن {$n}");
            $this->values($record, ['energy_kcal' => 10 * $n, 'protein_g' => 1, 'fat_g' => 1, 'carbohydrate_g' => 1]);
            ProductRecipeIngredient::create(['product_recipe_id' => $long->recipe->id, 'food_source_record_id' => $record->id, 'measure_unit_id' => $this->grams->id, 'amount' => 5, 'sort_order' => 10 + $n]);
        }
        $short = $this->dish('قصيرة');
        $this->enter($this->rand);
        $queries($short);

        $this->assertSame($queries($short), $queries($long));
    }

    // ---- its parts, on a bar of tabs

    /** @return array<string, string> the tabs on the bar with what each says beside its name */
    private function parts(Testable $page): array
    {
        $html = new \DOMDocument;
        @$html->loadHTML('<?xml encoding="utf-8">'.$page->html());
        $path = new \DOMXPath($html);
        $parts = [];
        foreach ($path->query('//*[contains(@class, "ns-recipe-tabs")]//*[@role="tab"]') as $tab) {
            $badge = $path->query('.//*[contains(concat(" ", @class, " "), " fi-badge ")]', $tab)->item(0);
            $said = trim((string) $badge?->textContent);
            $parts[trim(str_replace($said, '', (string) preg_replace('/\s+/u', ' ', $tab->textContent)))] = $said;
        }

        return $parts;
    }

    public function test_the_part_that_lacks_something_is_marked_and_opens_when_it_is_refused(): void
    {
        $product = $this->dish('كرات العدس');
        $this->enter($this->rand);
        $page = Livewire::test(EditRecipeReview::class, ['record' => $product->id]);
        $this->assertSame(['الوصفة' => '2', 'الطبخة' => '', 'مسبّبات الحساسية' => '', 'ملاحظات المراجعة' => ''], $this->parts($page));

        $page->set('data.recipe.weight_after_cooking_g', null);
        $this->assertSame('ناقصة', $this->parts($page)['الطبخة']);
        $page->assertSee('ناقصة: وزن الطبخة بعد الطبخ')->call('saveAndApprove');
        $this->assertStringContainsString('recipe-cooking', json_encode($page->effects['xjs'] ?? []));
        $this->assertSame(Status::Awaiting, $this->standing($product));

        // An open note is the first thing its page shows.
        app(ProductReviewNotes::class)->send($product, $this->rand, 'الزيت كتير؟');
        $page = Livewire::test(EditRecipeReview::class, ['record' => $product->id]);
        $this->assertSame('1', $this->parts($page)['ملاحظات المراجعة']);
        $page->assertSee('الزيت كتير؟');
    }

    public function test_the_reviewer_of_several_clients_sees_whose_meal_it_is(): void
    {
        $other = Brand::create(['name' => 'مطعم تاني']);
        $mine = $this->dish('كرات العدس');
        $this->dish('شوربة', [], $other);
        $this->enter($this->user(Access::REVIEWER, 'مراجع'));

        Livewire::test(ListRecipeReviews::class)
            ->assertSeeHtml('>'.$this->brand->name.'</p>')->assertSeeHtml('>مطعم تاني</p>');
        Livewire::test(EditRecipeReview::class, ['record' => $mine->id])->assertSee($this->brand->name);
    }

    /** Before they press: a notice opens the recipe itself, so its page says it as the table does. */
    public function test_a_nutritionist_is_told_their_name_will_show(): void
    {
        $told = 'اسمك بيظهر للناس بصفحة كل وجبة بتعتمدها.';
        $this->brand->update(['name' => 'تمر <b>ولوز</b>']);
        $product = $this->dish('كرات العدس');

        $this->enter($this->rand);
        Livewire::test(ListRecipeReviews::class)->assertSee($told);
        Livewire::test(EditRecipeReview::class, ['record' => $product->id])->assertSee($told)
            ->assertSee('تمر <b>ولوز</b>')->assertDontSee('تمر <b>ولوز</b>', false);
    }

    public function test_the_reviewer_is_not_named_nor_told_so(): void
    {
        $product = $this->dish('كرات العدس');

        $this->enter($this->user(Access::REVIEWER, 'مراجع'));
        Livewire::test(ListRecipeReviews::class)->assertOk()->assertDontSee('اسمك بيظهر');
        Livewire::test(EditRecipeReview::class, ['record' => $product->id])->assertOk()->assertDontSee('اسمك بيظهر');
    }

    public function test_one_press_approves_it_and_the_meal_is_on_the_site(): void
    {
        $product = $this->dish('كرات العدس');
        $this->enter($this->rand);
        $this->assertSame('1', RecipeReviewResource::getNavigationBadge());

        Livewire::test(ListRecipeReviews::class)
            ->callAction(TestAction::make('approve')->table($product))
            ->assertNotified('اعتُمدت «كرات العدس» وظهرت بالموقع')
            ->assertActionHidden(TestAction::make('approve')->table($product))
            ->assertActionVisible(TestAction::make('approved')->table($product));

        $this->assertSame(Status::Approved, $this->standing($product));
        $this->assertEqualsWithDelta(116, $this->officialKcal($product), 0.01);
        $this->assertSame($this->rand->id, (int) $product->recipe->fresh()->nutrition_approved_by);
        $this->assertSame([$product->id], array_column(app(MealCatalog::class)->meals(), 'id'));
        $this->assertNull(RecipeReviewResource::getNavigationBadge());
        $this->assertSame(['اعتُمدت قيم «كرات العدس»'], $this->bell($this->owner)->pluck(0)->all());
    }

    public function test_what_waits_comes_first_with_what_stops_each_and_the_filter_finds_it(): void
    {
        $unweighed = $this->dish('بلا وزن', ['weight_after_cooking_g' => null]);
        $impossible = $this->dish('مستحيل', ['weight_after_cooking_g' => 100]);
        $noted = $this->dish('عليها ملاحظة');
        app(ProductReviewNotes::class)->send($noted, $this->rand, 'الزيت كتير؟');
        $approved = $this->approvedDish('معتمدة من قبل');
        $good = $this->dish('جاهزة');

        $this->enter($this->rand);
        $table = Livewire::test(ListRecipeReviews::class)
            // What waits first, what is not finished after it, then its restaurant's turn, then the approved.
            ->assertCanSeeTableRecords([$good, $impossible, $unweighed, $noted, $approved], inOrder: true)
            ->assertSee('ناقصة: وزن الطبخة بعد الطبخ')
            ->assertSee($this->kept('رقم مستحيل: 29 غ مغذيات بكيس وزنه 20 غ'))
            ->assertSee('الزيت كتير؟')
            ->assertTableColumnStateSet('nutrient_energy_kcal', '—', $unweighed);
        foreach ([[$good, 'primary'], [$unweighed, 'gray'], [$impossible, 'gray'], [$noted, 'gray']] as [$product, $color]) {
            $table->assertActionHasColor(TestAction::make('approve')->table($product), $color);
        }

        // The impossible one is complete, so it waits for a decision too; the unweighed one does not.
        $this->assertSame('2', RecipeReviewResource::getNavigationBadge());

        $table->filterTable('status', 'waiting')->assertCanSeeTableRecords([$good, $impossible, $unweighed, $noted])->assertCanNotSeeTableRecords([$approved])
            ->filterTable('status', 'approved')->assertCanSeeTableRecords([$approved])->assertCanNotSeeTableRecords([$good, $impossible, $unweighed, $noted]);
    }

    public function test_a_changed_meal_says_what_changed_and_what_it_was(): void
    {
        $product = $this->approvedDish('كرات العدس');
        $this->setOil($product, 40);
        $this->enter($this->rand);

        $review = app(RecipeReviews::class)->one($product);
        $this->assertSame(['زيت من 20 غ لـ 40 غ'], $review->changes);
        $this->assertEqualsWithDelta(116, $review->wasKcal, 0.01);
        Livewire::test(ListRecipeReviews::class)
            ->assertSee($this->kept('تغيّرت: زيت من 20 غ لـ 40 غ'))
            ->assertSee('كانت 116.00')
            ->assertTableColumnStateSet('nutrient_energy_kcal', '152.00', $product);
    }

    public function test_those_ticked_are_approved_together(): void
    {
        [$first, $second, $third] = [$this->dish('أول'), $this->dish('تاني'), $this->dish('تالت')];
        $this->enter($this->rand);

        Livewire::test(ListRecipeReviews::class)
            ->selectTableRecords([$first->id, $second->id])
            ->callAction(TestAction::make('approveSelected')->table()->bulk())
            ->assertNotified('اعتُمدت وجبتين وظهرت بالموقع');

        $this->assertSame([Status::Approved, Status::Approved, Status::Awaiting], array_map($this->standing(...), [$first, $second, $third]));
    }

    public function test_numbers_that_changed_under_their_eyes_are_not_signed(): void
    {
        $product = $this->dish('كرات العدس');
        $this->enter($this->rand);
        $table = Livewire::test(ListRecipeReviews::class)->assertTableColumnStateSet('nutrient_energy_kcal', '116.00', $product);

        // Its restaurant doubles the oil while the table is open.
        $this->setOil($product, 40);
        $table->callAction(TestAction::make('approve')->table($product))->assertNotified('ما اعتُمدت')
            ->assertTableColumnStateSet('nutrient_energy_kcal', '152.00', $product);
        $this->assertSame(Status::Awaiting, $this->standing($product));

        // Drawn again with the new number: now they saw it.
        $table->callAction(TestAction::make('approve')->table($product))->assertNotified('اعتُمدت «كرات العدس» وظهرت بالموقع');
        $this->assertEqualsWithDelta(152, $this->officialKcal($product), 0.01);
    }

    public function test_search_finds_a_meal_by_what_is_in_it(): void
    {
        $product = $this->dish('كرات');
        $cream = Preparation::create(['brand_id' => $this->brand->id, 'name' => 'كريمة تمر', 'weight_after_g' => 200]);
        PreparationIngredient::create(['preparation_id' => $cream->id, 'food_source_record_id' => $this->lentils->id, 'measure_unit_id' => $this->grams->id, 'amount' => 200, 'sort_order' => 1]);
        $parfait = $this->dish('بارفيه');
        ProductRecipeIngredient::create(['product_recipe_id' => $parfait->recipe->id, 'preparation_id' => $cream->id, 'measure_unit_id' => $this->grams->id, 'amount' => 100, 'sort_order' => 3]);
        $this->enter($this->rand);

        Livewire::test(ListRecipeReviews::class)
            ->searchTable('كريمه')->assertCanSeeTableRecords([$parfait])->assertCanNotSeeTableRecords([$product])
            ->searchTable('عدس')->assertCanSeeTableRecords([$parfait, $product]);
    }

    public function test_the_reviewers_see_everyones_and_count_only_what_nobody_else_has(): void
    {
        $other = Brand::create(['name' => 'مطعم بلا أخصائي']);
        $linked = $this->dish('عند رند');
        $free = $this->dish('عند المراجع', brand: $other);
        $kitchen = $this->dish('مجدرة', brand: Brand::platform());

        $this->enter($this->user(Access::REVIEWER, 'مراجع'));
        Livewire::test(ListRecipeReviews::class)
            ->assertCanSeeTableRecords([$free, $linked], inOrder: true)->assertCanNotSeeTableRecords([$kitchen])
            ->assertActionVisible(TestAction::make('approve')->table($linked))
            ->filterTable('brand_id', $other->id)->assertCanNotSeeTableRecords([$linked]);
        $this->assertSame('1', RecipeReviewResource::getNavigationBadge());
    }

    public function test_nobody_else_opens_it(): void
    {
        $product = $this->dish('كرات');
        foreach ([$this->owner, $this->user(Access::NUTRITIONIST, 'أخصائي تاني')] as $user) {
            $this->enter($user);
            $this->assertFalse(RecipeReviewResource::canAccess(), $user->name);
            $this->assertFalse(RecipeReviewResource::canEdit($product), $user->name);
            $this->assertNull(RecipeReviewResource::getNavigationBadge());
        }
        $this->enter($this->user(Access::SUPER_ADMIN, 'المدير'));
        $this->assertFalse(RecipeReviewResource::canAccess());
        $this->get(RecipeReviewResource::getUrl('index'))->assertNotFound();
    }

    public function test_the_browser_cannot_ask_the_table_for_another_recipe(): void
    {
        $this->dish('كرات');
        $theirs = $this->dish('سر', brand: Brand::create(['name' => 'غيره']));
        $this->enter($this->rand);

        Livewire::test(ListRecipeReviews::class)->call('reviewOf', $theirs->id)->assertForbidden();
        Livewire::test(ListRecipeReviews::class)->call('approve', [$theirs->id])->assertForbidden();
        $this->assertSame(Status::Awaiting, $this->standing($theirs));
    }

    // ---- the recipe's page

    public function test_an_approved_recipe_they_edit_stays_approved_with_its_new_numbers(): void
    {
        $product = $this->approvedDish('كرات العدس');
        $this->enter($this->rand);
        $before = $product->recipe->fresh()->nutrition_approved_at;

        $page = Livewire::test(EditRecipeReview::class, ['record' => $product->getRouteKey()])
            ->assertSee('معتمدة وظاهرة للناس')->assertDontSee('احفظ واعتمد');
        $this->travel(5)->seconds();
        $this->typeOil($page, $product, 40)->assertSee('152')->assertSee('كانت')
            ->call('save')->assertHasNoFormErrors()->assertNotified('انحفظت، وهي معتمدة');

        $this->assertSame(Status::Approved, $this->standing($product));
        $this->assertEqualsWithDelta(152, $this->officialKcal($product), 0.01);
        $this->assertTrue($product->recipe->fresh()->nutrition_approved_at->gt($before));
        $this->assertSame([$product->id], array_column(app(MealCatalog::class)->meals(), 'id'));
        // Its restaurant hears what changed; they hear nothing of their own work.
        [$title, $body] = $this->bell($this->owner)->sole();
        $this->assertSame('أخصائيك عدّل «كرات العدس»', $title);
        $this->assertStringContainsString('زيت من 20 غ لـ 40 غ', $body);
        $this->assertStringContainsString('اطبخها هيك من هلّق', $body);
        $this->assertCount(0, $this->bell($this->rand));
    }

    public function test_an_edit_that_would_spoil_an_approved_meal_is_not_saved(): void
    {
        $product = $this->approvedDish('كرات العدس');
        $this->enter($this->rand);

        foreach ([null, 100] as $weight) {
            $page = Livewire::test(EditRecipeReview::class, ['record' => $product->getRouteKey()])->set('data.recipe.weight_after_cooking_g', $weight);
            $this->typeOil($page, $product, 60)->call('save')->assertNotified('ما انحفظت');

            $this->assertEqualsWithDelta(20, (float) $product->recipeIngredients()->where('food_source_record_id', $this->oil->id)->value('amount'), 0.001);
            $this->assertEqualsWithDelta(500, (float) $product->recipe->fresh()->weight_after_cooking_g, 0.001);
            $this->assertSame(Status::Approved, $this->standing($product));
            $this->assertEqualsWithDelta(116, $this->officialKcal($product), 0.01);
            $this->assertCount(0, $this->bell($this->owner));
        }
    }

    public function test_a_waiting_recipe_is_saved_to_wait_or_approved_in_the_same_press(): void
    {
        $product = $this->dish('كرات العدس');
        $this->enter($this->rand);
        DB::table('notifications')->delete();
        $page = Livewire::test(EditRecipeReview::class, ['record' => $product->getRouteKey()])->assertSee('احفظ واعتمد');

        $this->travel(5)->seconds();
        $this->typeOil($page, $product, 40)->call('save')->assertNotified('انحفظت، ولسا بانتظار الاعتماد')->assertNoRedirect();
        $this->assertSame(Status::Awaiting, $this->standing($product));
        $this->assertNull($this->officialKcal($product));
        $this->assertStringContainsString('زيت من 20 غ لـ 40 غ. لسا بانتظار الاعتماد', $this->bell($this->owner)->sole()[1]);

        // The same page again: it follows its own save.
        $this->travel(5)->seconds();
        $this->typeOil($page, $product, 60)->call('saveAndApprove')->assertHasNoFormErrors()
            ->assertNotified('اعتُمدت «كرات العدس» وظهرت بالموقع')->assertRedirect(RecipeReviewResource::getUrl('index'));
        $this->assertSame(Status::Approved, $this->standing($product));
        $this->assertEqualsWithDelta(188, $this->officialKcal($product), 0.01);
        [$title, $body] = $this->bell($this->owner)->last();
        $this->assertSame('اعتُمدت قيم «كرات العدس»', $title);
        $this->assertStringContainsString('أخصائيك عدّل عليها قبل الاعتماد: زيت من 40 غ لـ 60 غ', $body);
        $this->assertCount(0, $this->bell($this->rand));
    }

    public function test_a_waiting_recipe_that_cannot_be_approved_is_still_saved(): void
    {
        $product = $this->dish('كرات العدس', ['weight_after_cooking_g' => null]);
        $this->enter($this->rand);

        $page = Livewire::test(EditRecipeReview::class, ['record' => $product->getRouteKey()])->assertSee('ناقصة: وزن الطبخة بعد الطبخ');
        $this->typeOil($page, $product, 40)->call('saveAndApprove')->assertNotified('انحفظت، بس ما اعتُمدت')->assertNoRedirect();

        $this->assertSame(Status::Awaiting, $this->standing($product));
        $this->assertEqualsWithDelta(40, (float) $product->recipeIngredients()->where('food_source_record_id', $this->oil->id)->value('amount'), 0.001);
    }

    public function test_a_recipe_changed_elsewhere_is_not_written_over(): void
    {
        $product = $this->dish('كرات العدس');
        $this->enter($this->rand);
        $page = Livewire::test(EditRecipeReview::class, ['record' => $product->getRouteKey()]);

        $this->setOil($product, 40);
        $this->typeOil($page, $product, 60)->call('save')->assertNotified('ما انحفظت: الوصفة تغيّرت');

        $this->assertEqualsWithDelta(40, (float) $product->recipeIngredients()->where('food_source_record_id', $this->oil->id)->value('amount'), 0.001);
    }

    public function test_the_restaurants_own_edit_still_sends_it_back(): void
    {
        $product = $this->approvedDish('كرات العدس');
        $this->enter($this->owner);

        $page = Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])->assertDontSee('احفظ واعتمد');
        $this->travel(5)->seconds();
        $this->typeOil($page, $product, 40)->call('save')->assertHasNoFormErrors();

        $this->assertSame(Status::Changed, $this->standing($product));
        $this->assertSame([], array_column(app(MealCatalog::class)->meals(), 'id'));
        $this->assertSame(['«كرات العدس» من بيت المجدرة ينتظر اعتمادك'], $this->bell($this->rand)->pluck(0)->all());

        $this->expectExceptionObject(new HttpException(403));
        $page->instance()->saveAndApprove();
    }

    public function test_a_note_leaves_only_saving(): void
    {
        $product = $this->dish('كرات العدس');
        app(ProductReviewNotes::class)->send($product, $this->rand, 'الزيت كتير؟');
        $this->enter($this->rand);

        Livewire::test(EditRecipeReview::class, ['record' => $product->getRouteKey()])
            ->assertSee('عند المطعم للتعديل')->assertDontSee('احفظ واعتمد');
    }

    public function test_the_clients_preparations_can_be_used_and_no_other_brands(): void
    {
        $product = $this->dish('كرات العدس');
        $make = function (Brand $brand, string $name): Preparation {
            $cream = Preparation::create(['brand_id' => $brand->id, 'name' => $name, 'weight_after_g' => 200]);
            PreparationIngredient::create(['preparation_id' => $cream->id, 'food_source_record_id' => $this->lentils->id, 'measure_unit_id' => $this->grams->id, 'amount' => 200, 'sort_order' => 1]);

            return $cream;
        };
        $second = Brand::create(['name' => 'عميل تاني إلها']);
        app(BrandNutritionist::class)->assign($second, $this->rand->id);
        [$mine, $theirs] = [$make($this->brand, 'كريمة تمر'), $make($second, 'صوص')];
        $line = $product->recipeIngredients()->where('food_source_record_id', $this->oil->id)->value('product_recipe_ingredients.id');
        $this->enter($this->rand);

        // Even with the brand forged in the page's state.
        Livewire::test(EditRecipeReview::class, ['record' => $product->getRouteKey()])
            ->set('data.brand_id', $second->id)
            ->set("data.recipe.ingredients.record-{$line}.food_source_record_id", "p{$theirs->id}")
            ->call('save')->assertHasFormErrors(["recipe.ingredients.record-{$line}.food_source_record_id"]);
        Livewire::test(EditRecipeReview::class, ['record' => $product->getRouteKey()])
            ->set("data.recipe.ingredients.record-{$line}.food_source_record_id", "p{$mine->id}")
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame($mine->id, (int) ProductRecipeIngredient::find($line)->preparation_id);
        $this->assertSame($this->brand->id, (int) $product->fresh()->brand_id);
    }

    public function test_the_kitchens_dish_stays_approved_when_the_admin_edits_it(): void
    {
        $dish = $this->approvedDish('مجدرة', brand: Brand::platform());
        $this->enter($this->user(Access::SUPER_ADMIN, 'المدير'));

        $page = Livewire::test(EditKitchenDish::class, ['record' => $dish->getRouteKey()]);
        $this->travel(5)->seconds();
        $this->typeOil($page, $dish, 40)->call('save')->assertHasNoFormErrors()->assertNotified('انحفظت، وهي معتمدة');

        $this->assertSame(Status::Approved, $this->standing($dish));
        $this->assertEqualsWithDelta(152, $this->officialKcal($dish), 0.01);
        $this->assertSame(0, DB::table('notifications')->count());
    }

    // ---- the kept recipe

    public function test_the_migration_keeps_the_recipes_approved_and_unchanged(): void
    {
        $same = $this->approvedDish('معتمدة');
        $changed = $this->approvedDish('تغيّرت');
        $this->setOil($changed, 40);
        $waiting = $this->dish('بانتظار');
        $dates = DB::table('product_recipes')->pluck('updated_at', 'product_id')->all();

        $migration = require database_path('migrations/2026_12_28_000000_add_approved_recipe_to_product_recipes.php');
        $migration->down();
        $migration->up();

        $kept = DB::table('product_recipes')->pluck('approved_recipe', 'product_id');
        $this->assertSame([400, 20], array_column(json_decode($kept[$same->id], true)['lines'], 'amount'));
        $this->assertNull($kept[$changed->id]);
        $this->assertNull($kept[$waiting->id]);
        $this->assertSame($dates, DB::table('product_recipes')->pluck('updated_at', 'product_id')->all());
        $this->assertSame(Status::Approved, $this->standing($same));
        // Nothing kept: it says it changed, not what.
        $review = app(RecipeReviews::class)->one($changed);
        $this->assertSame([], $review->changes);
        $this->assertNull($review->wasKcal);
    }

    public function test_the_analysis_page_approves_only_the_numbers_it_showed(): void
    {
        $dish = $this->dish('مجدرة');
        $this->enter($this->user(Access::REVIEWER, 'مراجع'));
        $page = Livewire::withQueryParams(['product' => $dish->id])->test(RecipeAnalysis::class)->assertSee('لكل كيس');

        // Its restaurant writes more oil while the page is open.
        $this->setOil($dish, 60);
        $page->call('approveAnalysis')->assertNotified('ما اعتُمدت')->assertNoRedirect();
        $this->assertSame(Status::Awaiting, $this->standing($dish));

        // The page shows the new numbers now, and those are the ones approved.
        $page->call('approveAnalysis')->assertNotified('تم اعتماد التحليل');
        $this->assertSame(Status::Approved, $this->standing($dish));
    }

    public function test_the_products_filter_lists_every_meal_that_waits(): void
    {
        $new = $this->dish('جديدة');
        $changed = $this->approvedDish('تغيّرت');
        $approved = $this->approvedDish('معتمدة');
        $noted = $this->dish('عليها ملاحظة');
        app(ProductReviewNotes::class)->send($noted, $this->rand, 'راجع الزيت');
        $this->setOil($changed, 60);

        $this->enter($this->owner);
        Livewire::test(ListProducts::class)->filterTable('awaiting')
            ->assertCanSeeTableRecords([$new, $changed])->assertCanNotSeeTableRecords([$approved, $noted]);
    }

    public function test_a_hidden_meal_is_not_said_to_be_on_the_site(): void
    {
        $hidden = $this->dish('مخفية');
        $hidden->update(['is_active' => false]);
        $shown = $this->dish('ظاهرة');
        $this->enter($this->rand);

        Livewire::test(ListRecipeReviews::class)->callAction(TestAction::make('approve')->table($hidden))
            ->assertNotified('اعتُمدت «مخفية»، بس مخفية عن الموقع')
            ->callAction(TestAction::make('approve')->table($shown))->assertNotified('اعتُمدت «ظاهرة» وظهرت بالموقع');

        [$first, $second] = $this->owner->notifications()->whereIn('data->title', ['اعتُمدت قيم «مخفية»', 'اعتُمدت قيم «ظاهرة»'])
            ->get()->sortBy(fn ($n) => $n->data['title'] !== 'اعتُمدت قيم «مخفية»')->pluck('data')->values();
        $this->assertStringContainsString('لما تشغّل «ظاهر بالموقع»', $first['body']);
        $this->assertSame(['المنتج'], array_column($first['actions'], 'label'));
        $this->assertStringContainsString('ظهر بصفحة مطعمك', $second['body']);

        $this->enter($this->owner);
        Livewire::test(EditProduct::class, ['record' => $hidden->id])
            ->assertSee('معتمد، بس مخفي عن الموقع')->assertDontSee('معتمد وظاهر للناس');
        Livewire::test(EditProduct::class, ['record' => $shown->id])->assertSee('معتمد وظاهر للناس')
            ->assertSee('اعتمدها رند بتاريخ')->assertDontSee('بتروح للاعتماد');

        // The whole restaurant is switched off: its owner has no switch for that.
        $this->brand->update(['is_active' => false]);
        Livewire::test(EditProduct::class, ['record' => $shown->id])->assertSee('لما تفعّل الإدارة صفحة مطعمك');
    }

    public function test_a_new_product_already_says_who_will_approve_it(): void
    {
        $this->enter($this->owner);
        Livewire::test(CreateProduct::class)->assertSee('عند أخصائي مطعمك: رند')->assertDontSee('عند المراجع');

        app(BrandNutritionist::class)->assign($this->brand->fresh(), null);
        $this->enter($this->owner);
        Livewire::test(CreateProduct::class)->assertSee('عند المراجع');
    }
}
