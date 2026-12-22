<?php

namespace Tests\Feature;

use App\Enums\BrandKind;
use App\Models\Brand;
use App\Models\MealLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\MealFixtures;
use Tests\TestCase;

/**
 * "المطاعم" of "متابعتي": restaurants' and brands' meals with the person's grade, an allergen before
 * anything, and the sheet whose grade follows the amount.
 */
class FoodSectionTest extends TestCase
{
    use MealFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->setUpMeals();
        $this->travelTo(CarbonImmutable::parse('2026-11-25 13:00', 'Asia/Damascus'));
    }

    /** The owner's worked example, 1,839 kcal to lose: one meal = 552 kcal, 63 g carbohydrate, 18.4 g fat. */
    private function person(array $profile = []): User
    {
        $user = User::forceCreate(['name' => 'عامر', 'email' => uniqid().'@example.com', 'password' => 'x-secret-1', 'is_active' => true, 'email_verified_at' => now()]);
        $user->profile()->create([
            'sex' => 'male', 'birth_year' => now()->year - 24, 'height_cm' => 170, 'weight_kg' => 70,
            'daily_life' => 'home', 'exercises' => [['type' => 'walk', 'times' => 2, 'minutes' => 60]], 'training_days' => 2,
            'goal' => 'lose', 'allergies' => [], 'completed_at' => now(), ...$profile,
        ]);

        return $user;
    }

    /** Values for one serving of 250 g. */
    private function values(float $kcal, float $protein, float $carbs, float $fat): array
    {
        return array_map(fn (float $v) => $v / 2.5, ['energy_kcal' => $kcal, 'protein_g' => $protein, 'carbohydrate_g' => $carbs, 'fat_g' => $fat]);
    }

    /** @return list<string> */
    private function names(TestResponse $page): array
    {
        return array_map(fn ($c) => $c->meal->name, $page->assertOk()->viewData('choices'));
    }

    public function test_a_guest_is_sent_to_sign_in(): void
    {
        $this->get(route('site.food'))->assertRedirect(route('site.login'));
    }

    public function test_only_what_can_be_logged_is_listed(): void
    {
        $this->approvedMeal('مجدرة');
        $kitchen = $this->approvedMeal('مسبحة', ['brand_id' => Brand::platform()->id]);

        $page = $this->actingAs($this->person())->get(route('site.food'));
        $this->assertSame(['مجدرة'], $this->names($page));
        $this->get(route('site.food.meal', $kitchen->id))->assertNotFound();
        $this->get(route('site.food.meal', 9999))->assertNotFound();
    }

    public function test_the_order_the_filters_and_the_search(): void
    {
        $brand = Brand::create(['name' => 'كرالا', 'kind' => BrandKind::Brand]);
        $this->approvedMeal('خفيفة', per100g: $this->values(300, 10, 40, 11));
        $this->approvedMeal('دسمة', per100g: $this->values(620, 45, 30, 35)); // 90% over on fat
        $this->approvedMeal('وسط', ['brand_id' => $brand->id], per100g: $this->values(480, 20, 55, 21)); // 14% over on fat
        $this->actingAs($this->person());

        $this->assertSame(['خفيفة', 'وسط', 'دسمة'], $this->names($this->get(route('site.food'))));
        $this->assertSame(['خفيفة', 'وسط', 'دسمة'], $this->names($this->get(route('site.food', ['order' => 'kcal']))));
        $this->assertSame(['دسمة', 'وسط', 'خفيفة'], $this->names($this->get(route('site.food', ['order' => 'protein']))));
        $this->assertSame(['خفيفة', 'وسط'], $this->names($this->get(route('site.food', ['fits' => 1]))));
        $this->assertSame(['وسط'], $this->names($this->get(route('site.food', ['maker' => $brand->id]))->assertSee('صفحة كرالا')));
        $this->assertSame(['وسط'], $this->names($this->get(route('site.food', ['q' => 'كرالا']))));
        $this->get(route('site.food', ['q' => 'بيتزا']))->assertSee('ما لقينا وجبة هيك');
        // Odd input opens the page as it is.
        $this->assertCount(3, $this->names($this->get(route('site.food').'?q[]=1&maker=x&order[]=2&show=-5')));
    }

    public function test_an_allergen_comes_before_the_grade_and_unchecked_is_never_suitable(): void
    {
        $light = $this->values(300, 10, 40, 11);
        $holds = $this->approvedMeal('بالطحينة', ingredient: $this->ingredient('طحينة', null, ['sesame']), per100g: $light);
        $unknown = $this->approvedMeal('مجهولة', per100g: $light);
        $this->approvedMeal('سليمة', ingredient: $this->ingredient('رز', null, []), per100g: $light);

        $this->actingAs($this->person(['allergies' => ['sesame']]));
        $page = $this->get(route('site.food'));
        $this->assertSame(['سليمة', 'مجهولة', 'بالطحينة'], $this->names($page));
        $page->assertSeeInOrder(['سليمة', 'مناسبة جداً', 'مجهولة', 'الحساسية مو مفحوصة', 'بالطحينة', 'فيها السمسم']);
        $this->assertSame(['سليمة'], $this->names($this->get(route('site.food', ['fits' => 1]))));

        $this->get(route('site.food.meal', $holds->id))->assertSee('ما مننصحك فيها')->assertDontSee('كوجبة وحدة');
        $this->get(route('site.food.meal', $unknown->id))->assertSee('اسأل المطعم قبل ما تاكل')->assertSee('هاد عن الكمية بس، مو عن الحساسية.');

        // Without an allergy the same meals are judged on their numbers alone.
        $this->actingAs($this->person());
        $this->get(route('site.food'))->assertDontSee('الحساسية مو مفحوصة')->assertDontSee('فيها السمسم');
    }

    public function test_the_sheets_grade_follows_the_amount(): void
    {
        // 480 kcal, 21 g fat against 18.4 g a meal.
        $meal = $this->approvedMeal('وسط', per100g: $this->values(480, 20, 55, 21));
        $user = $this->person();
        (new MealLog)->forceFill([
            'user_id' => $user->id, 'eaten_on' => '2026-11-25', 'eaten_at' => now(), 'meal_type' => 'breakfast', 'name' => 'لبنة', 'amount' => 1,
            'energy_kcal' => 400, 'protein_g' => 20, 'carbohydrate_g' => 40, 'fat_g' => 15,
        ])->save();

        $sheet = $this->actingAs($user)->get(route('site.food.meal', $meal->id))->assertOk();
        $amounts = $sheet->viewData('amounts');
        $this->assertSame([0.25, 0.5, 0.75, 1.0, 1.5, 2.0], array_column($amounts, 'amount'));
        // Fat of its share: 86% of a ¾ plate, 114% of one, 171% of one and a half, 228% of two.
        $this->assertSame([4, 4, 4, 3, 2, 2], array_column($amounts, 'level'));
        $this->assertSame('ضمن حصة الوجبة من احتياجك.', $amounts[2]['why']);
        $this->assertSame('الدهون أكتر من حصة الوجبة من احتياجك.', $amounts[3]['why']);
        $this->assertSame(['energy_kcal' => 720, 'protein_g' => 30, 'carbohydrate_g' => 83, 'fat_g' => 32], $amounts[4]['values']);
        $this->assertSame([3, 1839, 400], [$sheet->viewData('first'), $sheet->viewData('need'), $sheet->viewData('eaten')]);
        // One plate has the grade of its card and of its own page.
        $this->assertSame($sheet->viewData('choice')->fit->level, $amounts[3]['level']);
        // One o'clock is lunch.
        $sheet->assertSee('value="lunch" required checked', false);
    }

    public function test_from_a_past_day_the_sheet_logs_to_it(): void
    {
        $meal = $this->approvedMeal('مجدرة');
        $this->actingAs($this->person())->get(route('site.daily.add', ['day' => '2026-11-24', 'meal' => 'dinner']))->assertRedirect(route('site.food'));
        $this->get(route('site.food'))->assertSee('رح تتسجّل على')->assertSee('مبارح');
        $this->get(route('site.food.meal', $meal->id))
            ->assertSee('name="day" value="2026-11-24"', false)->assertSee('value="dinner" required checked', false);

        $this->post(route('site.daily.store', $meal->id), ['amount' => 1, 'meal_type' => 'dinner', 'day' => '2026-11-24'])
            ->assertSessionHas('status', 'سجّلنا مجدرة (عشا، مبارح).');
        $this->get(route('site.food'))->assertDontSee('رح تتسجّل على');
    }

    public function test_without_a_complete_profile_the_meals_show_with_no_grade(): void
    {
        $meal = $this->approvedMeal('مجدرة');
        $this->actingAs($this->person(['goal' => null, 'daily_life' => null, 'completed_at' => null]));
        $this->get(route('site.food', ['fits' => 1]))->assertOk()->assertSee('مجدرة')->assertDontSee('بتناسبني')->assertDontSee('مناسبة جداً');
        $this->get(route('site.food.meal', $meal->id))->assertOk()->assertSee('كمّل ملفك')->assertDontSee('كوجبة وحدة')->assertDontSee('من يومك كله');
    }

    public function test_a_long_list_comes_in_parts_with_the_same_queries(): void
    {
        $this->approvedMeal('وجبة 0');
        $this->actingAs($this->person());
        $count = function (): int {
            $this->get(route('site.food')); // builds the shared cache
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('site.food'))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $few = $count();
        foreach (range(1, 29) as $i) {
            $this->approvedMeal("وجبة {$i}");
        }
        $this->assertSame($few, $count());
        $this->assertCount(24, $this->names($this->get(route('site.food'))->assertSee('اعرض كمان')));
        $this->assertCount(30, $this->names($this->get(route('site.food', ['show' => 48]))->assertDontSee('اعرض كمان')));
    }
}
