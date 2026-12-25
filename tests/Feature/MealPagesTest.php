<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Product;
use App\Models\User;
use App\Services\Nutrition\Criteria\PersonalCriteria;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ConsultationFixtures;
use Tests\Concerns\MealFixtures;
use Tests\TestCase;

/**
 * The meals pages and the personal verdict. The person is the design's example man
 * (2240 kcal, balanced): one meal = 672 kcal. The mujaddara serving (250 g) is 415 kcal.
 */
class MealPagesTest extends TestCase
{
    use ConsultationFixtures;
    use MealFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->setUpMeals();
    }

    private function person(array $profile = []): User
    {
        $user = User::forceCreate(['name' => 'سامر', 'email' => uniqid().'@example.com', 'password' => 'x-secret-1', 'is_active' => true, 'email_verified_at' => now()]);
        $user->profile()->create($profile + [
            'sex' => 'male', 'birth_year' => now()->year - 30, 'height_cm' => 178, 'weight_kg' => 80,
            'daily_life' => 'seated', 'work_days' => 7, 'goal' => 'lose', 'allergies' => [],
            'completed_at' => now(),
        ]);

        return $user;
    }

    public function test_a_guest_sees_the_meals_and_is_invited_to_sign_in(): void
    {
        $meal = $this->approvedMeal('مجدرة');

        $this->get(route('site.meals', ['from' => 'restaurant']))->assertOk()
            ->assertSee('مجدرة')
            ->assertSee('سجّل الدخول لترى مدى مناسبة كل وجبة')
            ->assertSee(route('site.meals.show', $meal), false);

        $this->get(route('site.meals.show', $meal))->assertOk()
            ->assertSee('القيم لصحن واحد')
            ->assertSee('415')
            ->assertSee('عدس')
            ->assertSee('أنشئ حسابك');
    }

    public function test_the_meals_come_in_pages_with_buttons_and_the_meal_page_has_a_back_button(): void
    {
        foreach (range(1, 25) as $day) {
            $this->approvedMeal('وجبة رقم '.$day, approvedAt: sprintf('2026-10-%02d', $day));
        }

        $first = $this->get(route('site.meals', ['from' => 'restaurant']))->assertOk()
            ->assertSee('وجبة رقم 25')
            ->assertDontSee('وجبة رقم 1<', false)
            ->assertSee('صفحات القائمة')
            ->assertSee(e(route('site.meals', ['from' => 'restaurant', 'page' => 2])), false);
        $this->assertStringContainsString('<span class="ns-num">25</span> وجبة', $first->getContent());

        $this->get(route('site.meals', ['from' => 'restaurant', 'page' => 2]))->assertOk()
            ->assertSee('وجبة رقم 1')
            ->assertDontSee('وجبة رقم 25');

        $meal = Product::query()->where('name', 'وجبة رقم 3')->firstOrFail();
        // A meal goes back to its own restaurant's page (the owner's decision 4a).
        $this->get(route('site.meals.show', $meal))->assertOk()
            ->assertSee('class="ns-back" href="'.route('site.brands.show', $this->brand->fresh()->slug ?? $this->brand->id).'"', false)
            ->assertSee('رجوع إلى بيت المجدرة');
    }

    public function test_every_meal_names_its_restaurant_with_a_link_to_its_page(): void
    {
        $meal = $this->approvedMeal('مجدرة');
        $restaurant = route('site.brands.show', $this->brand->fresh()->slug ?? $this->brand->id);
        $link = 'href="'.$restaurant.'">بيت المجدرة</a>';

        $this->get(route('site.meals', ['from' => 'restaurant']))->assertOk()
            ->assertSee($link, false)
            ->assertSee('href="'.route('site.meals.show', $meal).'">مجدرة</a>', false);   // the card still opens the meal
        $this->get('/')->assertSee($link, false);
        $this->get(route('site.meals.show', $meal))->assertSee($link, false);

        $this->actingAs($this->person());
        $this->get('/')->assertSee($link, false);                                         // the fit panel too

        // On the restaurant's own page the cards don't repeat its name.
        $html = $this->get($restaurant)->assertOk()->getContent();
        $this->assertStringNotContainsString('ns-dish__brand', $html);
    }

    /** A restaurant with an English name in its address is reached at once, not through a redirect. */
    public function test_the_link_to_a_restaurant_uses_its_name_in_the_address(): void
    {
        $this->brand->forceFill(['slug' => 'bayt-al-mjadra'])->save();
        $meal = $this->approvedMeal('مجدرة');

        foreach ([route('site.meals', ['from' => 'restaurant']), route('site.meals.show', $meal)] as $page) {
            $this->get($page)->assertOk()->assertSee('href="'.url('/restaurants/bayt-al-mjadra').'">بيت المجدرة</a>', false);
        }
    }

    public function test_an_unapproved_or_hidden_meal_is_not_found(): void
    {
        $hidden = $this->approvedMeal('موقوفة', ['is_active' => false]);
        $draft = Product::create(['brand_id' => $this->brand->id, 'name' => 'مسودة']);

        $this->get(route('site.meals.show', $hidden))->assertNotFound();
        $this->get(route('site.meals.show', $draft))->assertNotFound();
        $this->get(route('site.meals', ['from' => 'restaurant']))->assertDontSee('موقوفة')->assertDontSee('مسودة');
    }

    public function test_search_finds_a_meal_or_its_restaurant_whatever_the_spelling(): void
    {
        $this->approvedMeal('مجدرة');
        $this->approvedMeal('فتة باذنجان')->update(['brand_id' => Brand::create(['name' => 'مطعم الشام'])->id]);

        $this->get(route('site.meals', ['from' => 'restaurant', 'q' => 'مجدره']))->assertSee('مجدرة')->assertDontSee('فتة باذنجان');
        $this->get(route('site.meals', ['from' => 'restaurant', 'q' => 'الشآم']))->assertSee('فتة باذنجان')->assertDontSee('>مجدرة<', false);
        $this->get(route('site.meals', ['from' => 'restaurant', 'q' => 'شاورما']))->assertSee('ما في وجبات تطابق بحثك');
    }

    public function test_a_signed_in_person_gets_a_verdict_reasons_and_a_portion(): void
    {
        $meal = $this->approvedMeal('مجدرة');
        $this->actingAs($this->person());

        $this->get(route('site.meals.show', $meal))->assertOk()
            ->assertSee('مدى مناسبتها لك')
            ->assertSee('مناسبة جداً')
            ->assertSee('كُل الصحن كامل')
            // Three layers (5a): the verdict, the plate, the reason with its two figures; then the steps.
            ->assertSeeInOrder(['ضمن حدودك في هذه الوجبة.', 'حصتك بالوجبة نحو', 'وهذه الوجبة فيها', 'كيف حسبناها؟', 'السعرات في يومك'])
            ->assertSee('لا تتوفر قيمة الدهون المشبعة')      // no saturated fat value: named, not guessed
            ->assertDontSee('تفاصيل أكثر')->assertDontSee('نسبة الحصة من الاحتياج اليومي');
    }

    public function test_cards_show_the_verdict_and_the_filter_keeps_what_suits(): void
    {
        $this->approvedMeal('مجدرة');
        $this->approvedMeal('منسف كبير', per100g: ['energy_kcal' => 500, 'protein_g' => 12, 'carbohydrate_g' => 30, 'fat_g' => 25]);
        $this->actingAs($this->person());

        $this->get(route('site.meals', ['from' => 'restaurant']))->assertOk()
            ->assertSee('ns-dish__fit', false)
            ->assertSee('تحتاج انتباهاً')                   // 1250 kcal: 89% over 661, a target (step 2)
            ->assertSee('المناسبة لي');

        $this->get(route('site.meals', ['from' => 'restaurant', 'suits' => 1]))->assertSee('مجدرة')->assertDontSee('منسف كبير');
    }

    public function test_a_nutritionists_meal_limit_judges_as_a_strict_one(): void
    {
        // 250 g with 17.5 g fat: within the day's fat share (22 g), past the nutritionist's 15 g a meal.
        $meal = $this->approvedMeal('مجدرة', per100g: ['energy_kcal' => 166, 'protein_g' => 6, 'carbohydrate_g' => 24.8, 'fat_g' => 7, 'fiber_g' => 3]);
        $user = $this->person();
        $this->actingAs($user);
        $this->get(route('site.meals.show', $meal))->assertOk()->assertSee('مناسبة جداً');

        $this->linked($user, $nutritionist = $this->nutritionist());
        app(PersonalCriteria::class)->setByNutritionist($user, 'meal_fat_g', 15, $nutritionist->user);
        $this->get(route('site.criteria'))->assertSee('حدده أخصائيّك');
        $this->get(route('site.meals.show', $meal))->assertOk()
            ->assertSee('مناسبة باعتدال')
            ->assertSee('حصتك بالوجبة نحو <b class="ns-num">15</b> غرام، وهذه الوجبة فيها <b class="ns-num">18</b> غرام.', false)
            ->assertDontSee('قيد التوثيق')
            // The nutritionist's limit leads; its chain names them, and no reference of ours.
            ->assertSee('دهون فيها أكثر من الحد الذي حدّده لك أخصائيّك.')
            ->assertSee('دهون: حد للوجبة الواحدة 15 غ، حدّده لك أخصائيّك.')
            ->assertDontSee('المرجع:');
    }

    public function test_an_allergen_in_an_ingredient_makes_the_meal_unfit(): void
    {
        $bulgur = $this->ingredient('برغل', allergens: ['gluten']);
        $meal = $this->approvedMeal('مجدرة', ingredient: [$this->lentils, $bulgur]);
        $this->actingAs($this->person(['allergies' => ['gluten']]));

        $this->get(route('site.meals.show', $meal))->assertOk()
            ->assertSee('يحتوي على: الغلوتين')
            ->assertSee('غير مناسبة لك الآن')
            ->assertSee('فيها الغلوتين')
            ->assertSee('لا ننصح بها لك الآن');
    }

    public function test_unchecked_ingredients_warn_a_person_with_allergies(): void
    {
        $meal = $this->approvedMeal('مجدرة'); // lentils: never checked
        $this->actingAs($this->person(['allergies' => ['sesame']]));

        $this->get(route('site.meals.show', $meal))
            ->assertSee('لم نتحقق بعد من مسبّبات الحساسية في كل مكوّناتها، فتأكد منها مع المطعم.');
    }

    public function test_an_incomplete_profile_is_asked_to_finish_it(): void
    {
        $meal = $this->approvedMeal('مجدرة');
        $user = User::forceCreate(['name' => 'جديد', 'email' => 'new@example.com', 'password' => 'x-secret-1', 'is_active' => true, 'email_verified_at' => now()]);

        $this->actingAs($user)->get(route('site.meals.show', $meal))->assertOk()->assertSee('أكمل ملفك');
        $this->get(route('site.meals', ['from' => 'restaurant']))->assertSee('أكمل ملفك لترى مدى مناسبة كل وجبة لك');
    }

    public function test_the_home_cards_judge_the_meals_for_a_signed_in_person(): void
    {
        $meal = $this->approvedMeal('مجدرة');

        $this->get('/')->assertOk()->assertSee(route('site.meals.show', $meal), false)->assertDontSee('ns-dish__fit', false);

        $this->actingAs($this->person());
        $this->get('/')->assertOk()
            ->assertSee('ns-dish__fit', false)                 // the verdict sits on the meal's card
            ->assertDontSee('مثال توضيحي');
    }

    public function test_the_kitchen_dish_lists_every_known_value_in_its_groups(): void
    {
        $meal = $this->approvedMeal('فول مدمس', per100g: self::PER_100G + [
            'fat_sat_g' => 0.9, 'fat_mono_g' => 4.2, 'fat_poly_g' => 0.8, 'potassium_mg' => 245, 'vitamin_c_mg' => 7.3,
        ]);
        $meal->forceFill(['brand_id' => Brand::platform()->id])->saveQuietly();

        $this->get(route('site.meals.show', $meal))->assertOk()
            // The four main figures stay as they were.
            ->assertSee('سعرة حرارية')->assertSee('بروتين')
            ->assertSeeInOrder(['الدهون', 'المشبعة', 'الأحادية غير المشبعة', 'المتعددة غير المشبعة', 'المعادن', 'البوتاسيوم'])
            ->assertSee('10.5') // 4.2 g per 100 g, 250 g a serving
            // The values always shown keep their dash when unknown; the others are left out.
            ->assertSee('السكريات الكلية')->assertSee('الصوديوم')
            ->assertDontSee('الكوليسترول')->assertDontSee('المغنيسيوم')
            // Vitamins are folded, and only the known ones are listed.
            ->assertSee('<details class="ns-meal__group">', false)->assertSee('عرض الفيتامينات')
            ->assertSee('فيتامين C')->assertDontSee('فيتامين D')
            // The kitchen's dishes go back to the kitchen.
            ->assertSee('class="ns-back" href="'.route('site.kitchen').'"', false);
    }

    /** A restaurant's or brand's meal: the main values, then one line for saturated fat, sugars and salt (2b). */
    public function test_a_restaurant_meal_shows_the_main_values_only(): void
    {
        $meal = $this->approvedMeal('فول مدمس', per100g: self::PER_100G + [
            'fat_sat_g' => 0.9, 'fat_mono_g' => 4.2, 'potassium_mg' => 245, 'vitamin_c_mg' => 7.3,
        ]);

        $this->get(route('site.meals.show', $meal))->assertOk()
            ->assertSee('سعرة حرارية')->assertSee('بروتين')
            ->assertSeeInOrder(['دهون مشبعة', 'سكريات', 'صوديوم (ملح)'])
            ->assertDontSee('الأحادية غير المشبعة')->assertDontSee('البوتاسيوم')
            ->assertDontSee('عرض الفيتامينات')->assertDontSee('ns-meal__group', false);
    }

    public function test_a_meal_with_no_vitamin_has_no_vitamins_group(): void
    {
        $meal = $this->approvedMeal('مجدرة');
        $meal->forceFill(['brand_id' => Brand::platform()->id])->saveQuietly();

        $this->get(route('site.meals.show', $meal))->assertOk()
            ->assertSee('الدهون')->assertDontSee('عرض الفيتامينات');
    }
}
