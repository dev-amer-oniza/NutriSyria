<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MealFixtures;
use Tests\TestCase;

/** "Health goals" (the owner's decisions 1a 2a 3b 4a): the engine's own numbers, no meals per goal. */
class GoalsPageTest extends TestCase
{
    use MealFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->setUpMeals();
    }

    public function test_each_goal_has_its_section_with_the_engines_numbers(): void
    {
        $this->approvedMeal('مجدرة');

        $this->get(route('site.goals'))->assertOk()
            ->assertSeeInOrder(['خفض الوزن', 'بناء العضلات', 'ألياف أكثر', 'وجبات متوازنة'])
            ->assertSee('id="weight-loss"', false)
            ->assertSee('ننقص 500 سعرة')
            ->assertSee('1,200 سعرة للمرأة و1,500 للرجل')
            ->assertSee('نضيف 300 سعرة')
            ->assertSee('وإن كان وزنك ضمن الطبيعي، نحسبها لك')
            ->assertDontSee('سكري الحمل')
            ->assertDontSee('DASH')
            ->assertSee('28 غ في اليوم')
            ->assertSee('هذا ليس بديلاً عن طبيبك')
            ->assertDontSee('ns-dish')                       // no meals under a goal (3b)
            ->assertDontSee('قريباً');
    }

    public function test_the_numbers_follow_the_config(): void
    {
        config(['nutrition_criteria.goal_adjustment.lose' => -400]);

        $this->get(route('site.goals'))->assertSee('ننقص 400 سعرة')->assertDontSee('ننقص 500 سعرة');
    }

    public function test_the_next_step_depends_on_who_is_visiting(): void
    {
        $this->get(route('site.goals'))->assertSee(route('site.register'), false);

        $user = User::forceCreate(['name' => 'جديد', 'email' => 'new@example.com', 'password' => 'x-secret-1', 'is_active' => true, 'email_verified_at' => now()]);
        $this->actingAs($user)->get(route('site.goals'))->assertSee('أكمل ملفك')
            ->assertSee(route('site.onboarding.show', 'body'), false);

        $user->profile()->create([
            'sex' => 'male', 'birth_year' => now()->year - 30, 'height_cm' => 178, 'weight_kg' => 80,
            'daily_life' => 'physical', 'work_days' => 7, 'goal' => 'lose', 'allergies' => [], 'completed_at' => now(),
        ]);
        $this->actingAs($user->fresh())->get(route('site.goals'))->assertSee(route('site.meals', ['suits' => 1]), false);
    }

    public function test_the_homes_people_tab_opens_the_goals_page(): void
    {
        // The goal chips left the homepage with its redesign: the people tab leads here.
        $this->get('/')->assertOk()->assertSeeInOrder(['id="who-panel-people"', 'href="'.route('site.goals').'">ابدأ من هدفك'], false);
    }
}
