<?php

namespace Tests\Feature;

use App\Auth\Access;
use App\Enums\FoodRequestStatus;
use App\Enums\MealSource;
use App\Enums\MealType;
use App\Enums\ServingUnit;
use App\Filament\Clusters\Kitchen\Resources\FoodRequests\Pages\ListFoodRequests;
use App\Models\Brand;
use App\Models\FoodRequest;
use App\Models\MealLog;
use App\Models\Product;
use App\Models\User;
use App\Services\Daily\FoodRequests;
use App\Services\Nutrition\Criteria\PersonalCriteria;
use App\Services\Site\PublicCatalogCache;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Illuminate\Cache\Events\CacheHit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\Concerns\MealFixtures;
use Tests\TestCase;

/**
 * "يومي": "أكلتها" from a meal's page, what is left of the day, "ما لقيتها؟" sent to the
 * admin and answered, the four plates and the person's usual meals. The mujaddara plate (250 g)
 * is 415 kcal.
 */
class DailyLogTest extends TestCase
{
    use MealFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->setUpMeals();
        // 20:30 in Damascus: dinner time.
        $this->travelTo(CarbonImmutable::parse('2026-11-25 20:30', 'Asia/Damascus'));
    }

    private function person(string $name = 'سامر'): User
    {
        $user = User::forceCreate(['name' => $name, 'email' => uniqid().'@example.com', 'password' => 'x-secret-1', 'is_active' => true, 'email_verified_at' => now()]);
        $user->profile()->create([
            'sex' => 'male', 'birth_year' => now()->year - 30, 'height_cm' => 178, 'weight_kg' => 80,
            'daily_life' => 'seated', 'work_days' => 7, 'goal' => 'maintain', 'allergies' => [],
            'completed_at' => now(),
        ]);

        return $user;
    }

    private function need(User $user): float
    {
        return app(PersonalCriteria::class)->for($user)->get('energy_kcal')->value;
    }

    public function test_a_guest_is_sent_to_sign_in(): void
    {
        $this->get(route('site.daily'))->assertRedirect(route('site.login'));
        $meal = $this->approvedMeal('مجدرة');
        $this->post(route('site.daily.store', $meal), ['amount' => 1, 'meal_type' => 'lunch'])->assertRedirect(route('site.login'));
        $this->get(route('site.meals.show', $meal))->assertDontSee('أكلتها');
    }

    /** A meal sold by the piece: its page says "لقطعة واحدة", and pieces are logged by count (6a). */
    public function test_pieces_are_logged_by_count(): void
    {
        $user = $this->person();
        $meal = $this->approvedMeal('كوكيز');
        DB::table('product_recipes')->where('product_id', $meal->id)->update(['serving_unit' => 'piece']);
        app(PublicCatalogCache::class)->flush();

        $this->actingAs($user)->get(route('site.meals.show', $meal))->assertOk()
            ->assertSee('القيم لقطعة واحدة')
            ->assertSee('قطعتين')->assertSee('ست قطع')
            ->assertDontSee('نص الصحن');

        $this->post(route('site.daily.store', $meal), ['amount' => 3, 'meal_type' => 'dinner'])
            ->assertRedirect(route('site.daily'));
        $this->assertSame(ServingUnit::Piece, MealLog::sole()->serving_unit);
        $this->get(route('site.daily'))->assertSee('تلات قطع');

        // Half a piece is not an amount one may log.
        $this->post(route('site.daily.store', $meal), ['amount' => 0.5, 'meal_type' => 'dinner'])->assertSessionHasErrors('amount');
    }

    public function test_half_a_plate_is_logged_with_its_values_and_counted_from_the_day(): void
    {
        $user = $this->person();
        $meal = $this->approvedMeal('مجدرة');

        $this->actingAs($user)->get(route('site.meals.show', $meal))->assertOk()
            ->assertSee('أكلتها')
            ->assertSee('قديش أكلت من مجدرة؟')
            ->assertSee('نص الصحن')
            // The hour's meal is chosen first: dinner at 20:30.
            ->assertSeeInOrder(['value="dinner"', 'checked', 'value="snack"'], false)
            ->assertSee("type: 'dinner'", false);

        $this->post(route('site.daily.store', $meal), ['amount' => 0.5, 'meal_type' => 'dinner'])
            ->assertRedirect(route('site.daily'));

        $entry = MealLog::sole();
        $this->assertSame(MealType::Dinner, $entry->meal_type);
        $this->assertSame('2026-11-25', $entry->eaten_on->toDateString());
        $this->assertEqualsWithDelta(207.5, $entry->energy_kcal, 0.1);
        $this->assertEqualsWithDelta(7.5, $entry->protein_g, 0.1);

        $left = (int) round($this->need($user) - 208);
        $this->get(route('site.daily'))->assertOk()
            ->assertSee('باقيلك')
            ->assertSee(number_format($left))
            ->assertSee('مجدرة')
            ->assertSee('نص الصحن')
            ->assertSee('208');
    }

    /** The Syrian kitchen is general information: no button, no logging, no suggestion. */
    public function test_a_syrian_kitchen_dish_is_not_logged(): void
    {
        $user = $this->person();
        $dish = $this->approvedMeal('مسبّحة', ['brand_id' => Brand::platform()->id]);

        $this->actingAs($user)->get(route('site.meals.show', $dish))->assertOk()
            ->assertSee('مدى مناسبتها لك')
            ->assertDontSee('أكلتها');
        $this->post(route('site.daily.store', $dish), ['amount' => 1, 'meal_type' => 'dinner'])->assertNotFound();
        $this->assertSame(0, MealLog::count());
        $this->get(route('site.daily'))->assertOk()->assertDontSee('مسبّحة');

        // Asked for and added to the kitchen: the notice does not promise it will be counted.
        $this->post(route('site.daily.request'), ['food_name' => 'مسبحة', 'ingredients' => 'حمص وطحينة', 'meal_type' => 'dinner']);
        app(FoodRequests::class)->resolve(FoodRequest::sole(), $dish->id, $user);
        $body = $user->notifications()->where('data->format', 'site')->sole()->data['body'];
        $this->assertStringContainsString('بالمطبخ السوري', $body);
        $this->assertStringNotContainsString('بتنحسب', $body);
    }

    public function test_a_kept_value_does_not_change_when_the_recipe_does(): void
    {
        $user = $this->person();
        $meal = $this->approvedMeal('مجدرة');
        $this->actingAs($user)->post(route('site.daily.store', $meal), ['amount' => 1, 'meal_type' => 'lunch']);

        DB::table('food_nutrient_values')->where('product_id', $meal->id)->update(['amount_per_100g' => 999]);

        $this->assertEqualsWithDelta(415, MealLog::sole()->energy_kcal, 0.1);
    }

    public function test_an_odd_amount_or_a_hidden_meal_is_refused(): void
    {
        $user = $this->person();
        $meal = $this->approvedMeal('مجدرة');
        $hidden = Product::create(['brand_id' => $this->brand->id, 'name' => 'بلا اعتماد']);

        $this->actingAs($user)->from(route('site.meals.show', $meal))
            ->post(route('site.daily.store', $meal), ['amount' => 0.3, 'meal_type' => 'lunch'])
            ->assertSessionHasErrors('amount');
        $this->post(route('site.daily.store', $meal), ['amount' => 1, 'meal_type' => 'brunch'])->assertSessionHasErrors('meal_type');
        $this->post(route('site.daily.store', $hidden), ['amount' => 1, 'meal_type' => 'lunch'])->assertNotFound();

        $this->assertSame(0, MealLog::count());
    }

    public function test_only_my_own_entry_can_be_taken_off(): void
    {
        $me = $this->person();
        $other = $this->person('ليلى');
        $meal = $this->approvedMeal('مجدرة');
        $this->actingAs($other)->post(route('site.daily.store', $meal), ['amount' => 1, 'meal_type' => 'lunch']);
        $theirs = MealLog::sole();

        $this->actingAs($me)->delete(route('site.daily.destroy', $theirs->id))->assertNotFound();
        $this->assertTrue($theirs->exists());

        $this->actingAs($other)->delete(route('site.daily.destroy', $theirs->id))->assertRedirect();
        $this->assertSame(0, MealLog::count());
    }

    public function test_a_meal_is_logged_to_a_day_of_the_last_seven_and_no_further(): void
    {
        $user = $this->person();
        $meal = $this->approvedMeal('مجدرة');
        $post = fn (?string $day) => $this->actingAs($user)->post(route('site.daily.store', $meal), ['amount' => 1, 'meal_type' => 'lunch', 'day' => $day]);

        $post('2026-11-18')->assertRedirect(route('site.daily', ['date' => '2026-11-18']));
        $post('2026-11-17')->assertSessionHasErrors('day');
        $post('2026-11-26')->assertSessionHasErrors('day');
        $post('أمس')->assertSessionHasErrors('day');
        $this->assertSame('2026-11-18', MealLog::sole()->eaten_on->toDateString());

        // The hour it was written down is not the hour it was eaten.
        $this->get(route('site.daily', ['date' => '2026-11-18']))->assertOk()->assertSee('مجدرة')->assertSee('أكلت شي مو موجود')->assertDontSee('20:30');
        // Eight days back: read only.
        $this->get(route('site.daily', ['date' => '2026-11-17']))->assertOk()->assertDontSee('أكلت شي مو موجود')->assertSee('آخر 7 أيام');
    }

    public function test_a_past_day_is_kept_until_the_meal_is_logged(): void
    {
        $user = $this->person();
        $meal = $this->approvedMeal('مجدرة');
        $this->actingAs($user)->get(route('site.daily', ['date' => '2026-11-24']))->assertSee(route('site.daily.add', ['day' => '2026-11-24', 'meal' => 'dinner']), false);

        $this->get(route('site.daily.add', '2026-11-24'))->assertRedirect(route('site.food'));
        $page = $this->get(route('site.meals.show', $meal))->assertSee('رح تتسجّل على');
        // Which meal it was yesterday is not guessed from this hour.
        $page->assertSee("day: '2026-11-24', type: ''", false);

        $this->post(route('site.daily.store', $meal), ['amount' => 1, 'meal_type' => 'lunch', 'day' => '2026-11-24']);
        $this->get(route('site.meals.show', $meal))->assertSee("day: '2026-11-25', type: 'dinner'", false);

        // Opening today forgets it too, and so does half an hour.
        $this->get(route('site.daily.add', '2026-11-24'));
        $this->get(route('site.daily'));
        $this->get(route('site.meals.show', $meal))->assertDontSee('رح تتسجّل على');
        $this->get(route('site.daily.add', '2026-11-24'));
        $this->travel(31)->minutes();
        $this->get(route('site.meals.show', $meal))->assertDontSee('رح تتسجّل على');

        $this->get(route('site.daily.add', '2026-11-10'))->assertNotFound();
    }

    public function test_a_dish_we_lack_is_asked_for_on_a_past_day(): void
    {
        $this->actingAs($this->person())->post(route('site.daily.request'), [
            'food_name' => 'شاورما', 'ingredients' => 'دجاج وخبز وثوم', 'meal_type' => 'lunch', 'day' => '2026-11-24',
        ])->assertRedirect(route('site.daily', ['date' => '2026-11-24']));
        $this->assertSame('2026-11-24', MealLog::sole()->eaten_on->toDateString());
    }

    public function test_the_amount_is_changed_from_the_values_it_was_logged_with(): void
    {
        $user = $this->person();
        $meal = $this->approvedMeal('مجدرة');
        $this->actingAs($user)->post(route('site.daily.store', $meal), ['amount' => 0.25, 'meal_type' => 'lunch']);
        $entry = MealLog::sole();
        // The recipe changes later: the line keeps what was eaten.
        DB::table('food_nutrient_values')->where('product_id', $meal->id)->update(['amount_per_100g' => 999]);
        app(PublicCatalogCache::class)->flush();

        foreach ([2, 0.75, 1.5, 1] as $amount) {
            $this->patch(route('site.daily.update', $entry->id), ['amount' => $amount])->assertRedirect(route('site.daily'));
            $this->assertEqualsWithDelta(415 * $amount, $entry->refresh()->energy_kcal, 0.01);
            $this->assertEqualsWithDelta(62 * $amount, $entry->carbohydrate_g, 0.01);
        }

        $this->patch(route('site.daily.update', $entry->id), ['amount' => 5])->assertSessionHas('error');
        $this->patch(route('site.daily.update', $entry->id), ['amount' => 'كتير'])->assertSessionHasErrors('amount');
        $this->assertSame(1.0, $entry->refresh()->amount);
    }

    public function test_someone_elses_line_or_an_uncounted_one_has_no_amount_to_change(): void
    {
        $meal = $this->approvedMeal('مجدرة');
        $other = $this->person('ليلى');
        $this->actingAs($other)->post(route('site.daily.store', $meal), ['amount' => 1, 'meal_type' => 'lunch']);
        $theirs = MealLog::sole();

        $this->actingAs($me = $this->person())->patch(route('site.daily.update', $theirs->id), ['amount' => 2])->assertNotFound();
        app(FoodRequests::class)->request($me, 'شاورما', 'دجاج وخبز', MealType::Lunch);
        $asked = MealLog::whereBelongsTo($me)->sole();
        $this->patch(route('site.daily.update', $asked->id), ['amount' => 2])->assertSessionHas('error');
        $this->assertNull($asked->refresh()->energy_kcal);
    }

    public function test_a_removed_line_comes_back_and_only_the_last_one_is_kept(): void
    {
        $user = $this->person();
        $meal = $this->approvedMeal('مجدرة');
        foreach ([1, 0.5] as $amount) {
            $this->actingAs($user)->post(route('site.daily.store', $meal), ['amount' => $amount, 'meal_type' => 'lunch', 'day' => '2026-11-24']);
        }
        [$first, $second] = MealLog::orderBy('id')->get()->all();
        $day = route('site.daily', ['date' => '2026-11-24']);

        // Pressed twice, removing and undoing each do the same thing once.
        $this->delete(route('site.daily.destroy', $first->id))->assertRedirect($day);
        $this->delete(route('site.daily.destroy', $first->id))->assertRedirect($day);
        $this->get($day)->assertSee('تراجع')->assertSee(route('site.daily.restore', $first->id, false), false);
        $this->assertSame(1, MealLog::count());

        $this->actingAs($this->person('ليلى'))->post(route('site.daily.restore', $first->id))->assertNotFound();
        $this->actingAs($user)->post(route('site.daily.restore', $first->id))->assertRedirect($day);
        $this->post(route('site.daily.restore', $first->id))->assertRedirect($day);
        $this->assertSame(2, MealLog::count());

        $this->delete(route('site.daily.destroy', $first->id));
        $this->delete(route('site.daily.destroy', $second->id));
        $this->post(route('site.daily.restore', $first->id))->assertNotFound();
        $this->assertSame(1, MealLog::withTrashed()->count());
    }

    /** 545.45 is 545 on the card, the sheet and the day; and the total is what its lines add up to. */
    public function test_the_same_meal_is_the_same_number_everywhere(): void
    {
        $user = $this->person();
        $meal = $this->approvedMeal('رز بدجاج', per100g: ['energy_kcal' => 218.18, 'protein_g' => 10, 'carbohydrate_g' => 20, 'fat_g' => 10]);
        $this->actingAs($user)->get(route('site.meals.show', $meal))->assertSee('545')->assertDontSee('546');
        foreach ([1, 2] as $i) {
            $this->post(route('site.daily.store', $meal), ['amount' => 1, 'meal_type' => 'lunch']);
        }

        $page = $this->get(route('site.daily'))->assertSee('545')->assertDontSee('546');
        $this->assertSame(1090.0, $page->viewData('day')->eaten['energy_kcal']);
    }

    public function test_a_line_says_where_it_came_from(): void
    {
        $user = $this->person();
        $brand = Brand::create(['name' => 'كرالا', 'kind' => 'brand']);
        $this->actingAs($user);
        foreach ([$this->approvedMeal('مجدرة'), $this->approvedMeal('سلطة', ['brand_id' => $brand->id])] as $meal) {
            $this->post(route('site.daily.store', $meal), ['amount' => 1, 'meal_type' => 'lunch']);
        }

        $this->assertSame([MealSource::Restaurant, MealSource::Brand], MealLog::orderBy('id')->get()->pluck('source')->all());
        $this->get(route('site.daily'))->assertSeeInOrder(['مجدرة', 'مطعم', 'سلطة', 'براند']);
    }

    public function test_a_past_day_of_the_week_shows_its_own_meals_and_a_future_one_is_today(): void
    {
        $user = $this->person();
        $meal = $this->approvedMeal('مجدرة');
        $this->actingAs($user)->post(route('site.daily.store', $meal), ['amount' => 1, 'meal_type' => 'lunch']);

        $this->travelTo(CarbonImmutable::parse('2026-11-26 09:00', 'Asia/Damascus'));

        $this->get(route('site.daily'))->assertOk()->assertSee('فاضي')
            ->assertSee('اليوم، الخميس 26 تشرين التاني');
        $this->get(route('site.daily', ['date' => '2026-11-25']))->assertOk()
            ->assertSee('مجدرة')->assertSee('رجوع لليوم');
        $this->get(route('site.daily', ['date' => '2026-12-30']))->assertOk()->assertSee('اليوم، الخميس 26 تشرين التاني');
        $this->get(route('site.daily', ['date' => 'garbage']))->assertOk();
    }

    public function test_the_weeks_go_back_as_far_as_the_first_meal_logged(): void
    {
        $user = $this->person();
        $meal = $this->approvedMeal('مجدرة');

        // Nothing logged yet: no week to go back to, and no week after this one.
        $this->actingAs($user)->get(route('site.daily'))->assertOk()
            ->assertDontSee('rel="prev"', false)->assertDontSee('rel="next"', false)
            ->assertSee('21 – 27 تشرين التاني');

        // A meal logged on Monday 2026-11-10, two weeks before this one (Saturday 21 to Friday 27).
        $this->travelTo(CarbonImmutable::parse('2026-11-10 13:00', 'Asia/Damascus'));
        $this->post(route('site.daily.store', $meal), ['amount' => 1, 'meal_type' => 'lunch']);
        $this->travelTo(CarbonImmutable::parse('2026-11-25 20:30', 'Asia/Damascus'));

        $this->get(route('site.daily'))->assertOk()
            ->assertSee(route('site.daily', ['date' => '2026-11-18']), false)
            ->assertDontSee('rel="next"', false);

        $this->get(route('site.daily', ['date' => '2026-11-18']))->assertOk()
            ->assertSee('14 – 20 تشرين التاني')
            ->assertSee(route('site.daily', ['date' => '2026-11-11']), false)
            // The week after is this one: it opens today itself.
            ->assertSee('rel="next"', false);

        // The week of the first meal: it shows, and there is nothing before it.
        $this->get(route('site.daily', ['date' => '2026-11-11']))->assertOk()
            ->assertSee('7 – 13 تشرين التاني')
            ->assertDontSee('rel="prev"', false)
            ->assertSee(route('site.daily', ['date' => '2026-11-10']), false);

        $this->get(route('site.daily', ['date' => '2026-11-10']))->assertOk()->assertSee('مجدرة');
    }

    public function test_without_a_profile_the_day_asks_to_complete_it(): void
    {
        $user = User::forceCreate(['name' => 'جديد', 'email' => 'n@example.com', 'password' => 'x-secret-1', 'is_active' => true, 'email_verified_at' => now()]);

        $this->actingAs($user)->get(route('site.daily'))->assertOk()
            ->assertSee('كمّل ملفك');
    }

    public function test_a_missing_dish_goes_to_the_admin_and_shows_on_the_day_without_values(): void
    {
        $admin = User::forceCreate(['name' => 'المدير', 'email' => 'admin@example.com', 'password' => 'x-secret-1', 'is_active' => true]);
        $admin->assignRole(Access::SUPER_ADMIN);
        $user = $this->person();

        $this->actingAs($user)->post(route('site.daily.request'), [
            'food_name' => 'شاورما  دجاج', 'ingredients' => 'خبز صاج، دجاج، توم، مخلل', 'meal_type' => 'dinner',
        ])->assertRedirect(route('site.daily'));

        $request = FoodRequest::sole();
        $this->assertSame('شاورما دجاج', $request->name);
        $this->assertSame(FoodRequestStatus::Pending, $request->status);
        $entry = MealLog::sole();
        $this->assertNull($entry->energy_kcal);
        $this->assertSame($request->id, $entry->food_request_id);

        $this->assertSame(1, $admin->notifications()->count());

        $this->get(route('site.daily'))->assertOk()
            ->assertSee('وصلنا طلبك')
            ->assertSee('طلبنا إضافتها، ما انحسبت لسا')
            // Nothing counted: all of the day is left.
            ->assertSee(number_format(round($this->need($user))));
    }

    public function test_a_request_needs_its_ingredients(): void
    {
        $user = $this->person();

        $this->actingAs($user)->from(route('site.daily'))->post(route('site.daily.request'), [
            'food_name' => 'شاورما', 'ingredients' => '', 'meal_type' => 'dinner',
        ])->assertSessionHasErrors('ingredients');

        $this->assertSame(0, FoodRequest::count());
        $this->assertSame(0, MealLog::count());
    }

    public function test_the_admin_links_every_request_for_one_dish_and_each_person_hears(): void
    {
        $first = $this->person();
        $second = $this->person('ليلى');
        $this->actingAs($first)->post(route('site.daily.request'), ['food_name' => 'كبّة مقلية', 'ingredients' => 'برغل ولحمة', 'meal_type' => 'lunch']);
        $this->actingAs($second)->post(route('site.daily.request'), ['food_name' => 'كبة مقلية', 'ingredients' => 'برغل، لحمة، صنوبر', 'meal_type' => 'lunch']);
        $this->actingAs($second)->post(route('site.daily.request'), ['food_name' => 'فلافل', 'ingredients' => 'حمص وكزبرة', 'meal_type' => 'lunch']);
        $meal = $this->approvedMeal('كبة مقلية');

        $this->signInAs();
        $component = Livewire::test(ListFoodRequests::class)
            ->assertCanSeeTableRecords(FoodRequest::all())
            ->assertSee('2 أشخاص');

        $component->callAction(TestAction::make('added')->table(FoodRequest::where('user_id', $first->id)->first()), ['product_id' => $meal->id])
            ->assertHasNoActionErrors();

        $this->assertSame(2, FoodRequest::where('status', FoodRequestStatus::Added)->where('product_id', $meal->id)->count());
        $this->assertSame(FoodRequestStatus::Pending, FoodRequest::where('name', 'فلافل')->value('status'));
        foreach ([$first, $second] as $person) {
            $notice = $person->notifications()->where('data->format', 'site')->sole();
            $this->assertStringContainsString('كبة مقلية', $notice->data['title']);
            $this->assertSame(route('site.meals.show', $meal->id, absolute: false), $notice->data['url']);
        }

        $component->callAction(TestAction::make('dismiss')->table(FoodRequest::where('name', 'فلافل')->first()), ['note' => 'قريباً'])
            ->assertHasNoActionErrors();
        $this->assertSame(FoodRequestStatus::Dismissed, FoodRequest::where('name', 'فلافل')->value('status'));
    }

    public function test_the_admin_deletes_a_request_and_the_persons_day_keeps_its_line(): void
    {
        $user = $this->person();
        $this->actingAs($user)->post(route('site.daily.request'), ['food_name' => 'شاورما', 'ingredients' => 'خبز ودجاج', 'meal_type' => 'dinner']);
        $this->actingAs($user)->post(route('site.daily.request'), ['food_name' => 'فلافل', 'ingredients' => 'حمص وكزبرة', 'meal_type' => 'dinner']);
        $this->actingAs($user)->post(route('site.daily.request'), ['food_name' => 'كبة', 'ingredients' => 'برغل ولحمة', 'meal_type' => 'lunch']);

        $this->signInAs();
        $component = Livewire::test(ListFoodRequests::class)
            ->callAction(TestAction::make('delete')->table(FoodRequest::where('name', 'شاورما')->first()))
            ->assertHasNoActionErrors();

        $this->assertNull(FoodRequest::where('name', 'شاورما')->first());
        // Still on the day, not counted, and nobody was told.
        $this->assertSame(3, MealLog::count());
        $this->assertNull(MealLog::where('name', 'شاورما')->value('food_request_id'));
        $this->assertSame(0, $user->notifications()->count());

        $component->callTableBulkAction('delete', FoodRequest::all())->assertHasNoTableBulkActionErrors();
        $this->assertSame(0, FoodRequest::count());
        $this->assertSame(3, MealLog::whereNull('energy_kcal')->count());

        $this->actingAs($user)->get(route('site.daily'))->assertOk()->assertSee('فلافل');
    }

    public function test_only_the_admin_sees_the_requested_foods(): void
    {
        $this->signInAs(Access::NUTRITIONIST);
        $this->get(ListFoodRequests::getUrl())->assertForbidden();
    }

    public function test_the_four_plates_hold_the_days_meals(): void
    {
        $user = $this->person();
        $meal = $this->approvedMeal('مجدرة');
        foreach (['lunch', 'lunch', 'snack'] as $type) {
            $this->actingAs($user)->post(route('site.daily.store', $meal), ['amount' => 1, 'meal_type' => $type]);
        }

        $page = $this->get(route('site.daily'))->assertOk()
            ->assertSeeInOrder(['شو أكلت؟', 'فطور', 'فاضي', 'غدا', '830', 'عشا', 'فاضي', 'سناك', '415'])
            // Adding from a plate keeps the plate's meal.
            ->assertSee(route('site.daily.add', ['day' => '2026-11-25', 'meal' => 'snack']), false);
        $this->assertSame([0, 2, 0, 1], array_map('count', array_values($page->viewData('plates'))));

        $this->get(route('site.daily.add', ['day' => '2026-11-25', 'meal' => 'snack']))->assertRedirect(route('site.food'));
        $this->get(route('site.meals.show', $meal))->assertSee("day: '2026-11-25', type: 'snack'", false);
    }

    /** The page's script adds up the lines itself: its values are the ones each line was logged with. */
    public function test_the_page_hands_its_script_each_line_and_its_amounts(): void
    {
        $user = $this->person();
        $this->actingAs($user)->post(route('site.daily.store', $this->approvedMeal('مجدرة')), ['amount' => 0.5, 'meal_type' => 'lunch']);

        $state = $this->get(route('site.daily'))->viewData('state');
        $this->assertCount(1, $state['lines']);
        $this->assertEqualsWithDelta(415, $state['lines'][0]['per']['energy_kcal'], 0.001);
        $this->assertSame(['¼', '½', '¾', '1', '1½', '2'], array_column($state['lines'][0]['steps'], 'short'));
        $this->assertSame($this->need($user), $state['needs']['energy_kcal']);

        $this->patchJson($state['lines'][0]['url'], ['amount' => 0.75])->assertNoContent();
        $this->assertSame(0.75, MealLog::sole()->amount);
        $this->patchJson($state['lines'][0]['url'], ['amount' => 9])->assertStatus(422);
    }

    public function test_a_meal_eaten_twice_at_breakfast_is_offered_there_with_its_usual_amount(): void
    {
        $user = $this->person();
        $usual = $this->approvedMeal('فول');
        $once = $this->approvedMeal('عجة');
        $log = fn ($meal, float $amount, string $day) => $this->actingAs($user)->post(route('site.daily.store', $meal), ['amount' => $amount, 'meal_type' => 'breakfast', 'day' => $day]);
        $log($usual, 0.5, '2026-11-22');
        $log($usual, 0.5, '2026-11-23');
        $log($usual, 1, '2026-11-24');
        $log($once, 1, '2026-11-24');

        $offered = fn (string $type) => array_map(fn ($u) => [$u['meal']->name, $u['amount']], $this->get(route('site.daily'))->viewData('usual')[$type]);
        $this->assertSame([['فول', 0.5]], $offered('breakfast'));
        $this->assertSame([], $offered('lunch'));

        // On the plate already, or no longer on the site: not offered.
        $log($usual, 0.5, '2026-11-25');
        $this->assertSame([], $offered('breakfast'));
        MealLog::whereDate('eaten_on', '2026-11-25')->forceDelete();
        $usual->update(['is_active' => false]);
        $this->assertSame([], $offered('breakfast'));
    }

    public function test_the_sheet_offers_what_was_eaten_last_with_its_amount(): void
    {
        $user = $this->person();
        [$first, $second] = [$this->approvedMeal('مجدرة'), $this->approvedMeal('فول')];
        // Before anything is logged: the newest meals of the restaurants.
        $this->actingAs($user)->get(route('site.daily'))->assertSee('من المطاعم والبراندات')->assertDontSee('أكلاتك الأخيرة');

        foreach ([[$first, 1], [$second, 2], [$first, 0.5]] as [$meal, $amount]) {
            $this->post(route('site.daily.store', $meal), ['amount' => $amount, 'meal_type' => 'lunch']);
        }
        $page = $this->get(route('site.daily'))->assertSee('أكلاتك الأخيرة')->assertSee(route('site.daily.store', $first), false);
        $this->assertSame([['مجدرة', 0.5], ['فول', 2.0]], array_map(fn ($r) => [$r['meal']->name, $r['amount']], $page->viewData('recent')));

        // A day that is closed has no sheet.
        $this->get(route('site.daily', ['date' => '2026-11-01']))->assertDontSee('add-sheet');
    }

    public function test_the_sheet_finds_meals_by_name_or_restaurant_but_not_the_kitchens(): void
    {
        $meal = $this->approvedMeal('مجدرة أصلية');
        $this->approvedMeal('مجدرة المطبخ')->update(['brand_id' => Brand::platform()->id]);
        app(PublicCatalogCache::class)->flush();
        $this->get(route('site.daily.search', ['q' => 'مجدرة']))->assertRedirect(route('site.login'));

        $this->actingAs($this->person());
        foreach (['مجدره', 'بيت المجدرة'] as $text) {
            $this->get(route('site.daily.search', ['q' => $text]))->assertOk()
                ->assertSee('مجدرة أصلية')->assertSee(route('site.daily.store', $meal), false)
                ->assertSee('415')->assertDontSee('مجدرة المطبخ');
        }
        $this->get(route('site.daily.search', ['q' => '<b>x']))->assertOk()->assertSee('ما لقينا «&lt;b&gt;x»', false);
    }

    public function test_logging_can_be_undone_too(): void
    {
        $user = $this->person();
        $this->actingAs($user)->post(route('site.daily.store', $this->approvedMeal('مجدرة')), ['amount' => 1, 'meal_type' => 'lunch'])
            ->assertSessionHas('undo', ['url' => route('site.daily.destroy', MealLog::sole()->id, false), 'method' => 'DELETE']);
        $this->get(route('site.daily'))->assertSee('تراجع');
    }

    public function test_a_day_over_the_need_says_so(): void
    {
        $user = $this->person();
        $big = $this->approvedMeal('صحن كبير');
        foreach (range(1, 7) as $i) {
            $this->actingAs($user)->post(route('site.daily.store', $big), ['amount' => 1, 'meal_type' => 'lunch']);
        }

        $this->get(route('site.daily'))->assertOk()->assertSee('زدت')->assertSee(number_format(2905 - $this->need($user)));
    }

    public function test_the_day_reads_the_same_number_of_queries_whatever_was_eaten(): void
    {
        $user = $this->person();
        $meal = $this->approvedMeal('مجدرة');
        $this->actingAs($user)->post(route('site.daily.store', $meal), ['amount' => 1, 'meal_type' => 'lunch']);
        $this->get(route('site.daily'))->assertOk();

        $count = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('site.daily'))->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $few = $count();
        foreach (range(1, 12) as $i) {
            $this->post(route('site.daily.store', $meal), ['amount' => 0.25, 'meal_type' => 'snack']);
        }
        $this->post(route('site.daily.request'), ['food_name' => 'شاورما', 'ingredients' => 'خبز ودجاج', 'meal_type' => 'dinner']);

        $this->assertSame($few, $count());
    }

    public function test_the_account_menu_holds_everything_about_me(): void
    {
        $user = $this->person();

        $this->actingAs($user)->get(route('home'))->assertOk()
            ->assertSee('aria-label="حسابي: سامر"', false)
            ->assertSee(route('site.daily'))
            ->assertDontSee('احتياجي اليومي</a>', false)
            ->assertSee(route('site.my-nutritionist'))
            ->assertSee('تسجيل الخروج')
            ->assertDontSee('معلومات الحساب');
    }

    public function test_the_hour_picks_the_meal(): void
    {
        $this->assertSame(MealType::Breakfast, MealType::forHour(6));
        $this->assertSame(MealType::Breakfast, MealType::forHour(10));
        $this->assertSame(MealType::Lunch, MealType::forHour(11));
        $this->assertSame(MealType::Lunch, MealType::forHour(16));
        $this->assertSame(MealType::Dinner, MealType::forHour(17));
        $this->assertSame(MealType::Dinner, MealType::forHour(23));
    }

    /** Reading it opens the whole list of meals, so a day of many meals must not read it for each. */
    public function test_the_day_reads_the_meals_from_the_cache_once(): void
    {
        $user = $this->person();
        foreach (['مجدرة', 'فول', 'عجة'] as $name) {
            $meal = $this->approvedMeal($name);
            foreach (['breakfast', 'lunch'] as $type) {
                $this->actingAs($user)->post(route('site.daily.store', $meal), ['amount' => 1, 'meal_type' => $type]);
            }
        }
        $this->get(route('site.daily'));

        $this->app->forgetScopedInstances();
        $read = 0;
        Event::listen(CacheHit::class, function (CacheHit $hit) use (&$read) {
            $read += str_ends_with($hit->key, '.meals') ? 1 : 0;
        });
        $this->get(route('site.daily'))->assertOk()->assertSee('عجة');
        $this->assertSame(1, $read);
    }
}
