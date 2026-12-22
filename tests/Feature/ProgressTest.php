<?php

namespace Tests\Feature;

use App\Auth\Access;
use App\Data\Daily\Progress;
use App\Models\MealLog;
use App\Models\User;
use App\Services\Nutrition\Criteria\PersonalCriteria;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * "تقدّمي" and the sections of "متابعتي": a week against the needs each day had, kept as they
 * were; the mean of whole recorded days; and where signing in leads.
 */
class ProgressTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        // A Wednesday: its week began on Saturday 21 November.
        $this->travelTo(CarbonImmutable::parse('2026-11-25 20:30', 'Asia/Damascus'));
    }

    /** The owner's worked example: 1,839 to lose, 2,339 to stay. */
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

    private function ate(User $user, string $day, ?float $kcal, float $protein = 20): void
    {
        (new MealLog)->forceFill([
            'user_id' => $user->id, 'eaten_on' => $day, 'eaten_at' => now(), 'meal_type' => 'lunch', 'name' => 'مجدرة', 'amount' => 1,
            'energy_kcal' => $kcal, 'protein_g' => $kcal === null ? null : $protein, 'carbohydrate_g' => $kcal === null ? null : 60, 'fat_g' => $kcal === null ? null : 15,
        ])->save();
    }

    private function progress(array $query = []): Progress
    {
        return $this->get(route('site.progress', $query))->assertOk()->viewData('progress');
    }

    public function test_a_guest_is_sent_to_sign_in(): void
    {
        $this->get(route('site.progress'))->assertRedirect(route('site.login'));
    }

    public function test_the_mean_is_of_whole_recorded_days_only(): void
    {
        $user = $this->person();
        $this->ate($user, '2026-11-21', 1000.4);
        $this->ate($user, '2026-11-21', 500.4);   // 1,500 that day
        $this->ate($user, '2026-11-22', 1800);
        $this->ate($user, '2026-11-24', 2100);
        $this->ate($user, '2026-11-25', 300);     // today, not over

        $page = $this->actingAs($user)->get(route('site.progress'))->assertOk()->assertSee('هالأسبوع')->assertSee('1,800');
        $mean = $page->viewData('progress')->mean();
        $this->assertSame(['eaten' => 1800.0, 'need' => 1839.0], $mean['energy_kcal']); // (1500 + 1800 + 2100) / 3
        $this->assertSame(['eaten' => 27.0, 'need' => 112.0], $mean['protein_g']);      // (40 + 20 + 20) / 3

        // The 23rd had nothing: no bar's worth of zero, and out of the mean.
        $this->assertNull($page->viewData('progress')->days[2]['eaten']);

        // A dish not counted yet takes its day out: two days are left.
        $this->ate($user, '2026-11-24', null);
        $this->assertNull($this->progress()->mean());
    }

    public function test_past_days_keep_the_need_they_had(): void
    {
        $user = $this->person();
        foreach (['2026-11-21', '2026-11-22', '2026-11-23'] as $day) {
            $this->ate($user, $day, 1839);
        }
        $this->travelTo(CarbonImmutable::parse('2026-11-23 10:00', 'Asia/Damascus'));
        $this->actingAs($user)->get(route('site.daily'))->assertOk();
        $this->get(route('site.daily'));
        $this->assertDatabaseCount('daily_needs', 1); // written once, not on every visit

        $this->travelTo(CarbonImmutable::parse('2026-11-25 10:00', 'Asia/Damascus'));
        $user->profile->update(['goal' => 'maintain']);
        app()->forgetScopedInstances();
        $this->actingAs($user->fresh());

        $needs = array_map(fn (array $d) => round($d['needs']['energy_kcal']), $this->progress()->days);
        // The new goal from the day it was seen; the days before keep theirs (the 21st and 22nd: the nearest kept).
        $this->assertSame([1839.0, 1839.0, 1839.0, 1839.0, 2339.0, 2339.0, 2339.0], $needs);
        $this->assertTrue($this->progress()->guessed);
        $this->assertDatabaseCount('daily_needs', 2);

        // The day's own page says the same as its bar.
        $this->assertSame(1839.0, round($this->get(route('site.daily', ['date' => '2026-11-23']))->viewData('day')->needs['energy_kcal']));
        $this->assertSame(2339.0, round($this->get(route('site.daily'))->viewData('day')->needs['energy_kcal']));
    }

    public function test_changing_and_changing_back_in_one_day_keeps_the_last(): void
    {
        $user = $this->person();
        foreach (['lose', 'gain', 'lose'] as $goal) {
            $user->profile->update(['goal' => $goal]);
            app()->forgetScopedInstances();
            $this->actingAs($user->fresh())->get(route('site.progress'))->assertOk();
        }
        $this->assertDatabaseCount('daily_needs', 1);
        $this->assertSame(1839.0, round((float) DB::table('daily_needs')->value('energy_kcal')));
        $this->assertSame(1839.0, round(app(PersonalCriteria::class)->for($user->fresh())->get('energy_kcal')->value));
    }

    public function test_the_first_days_count_up_to_the_mean(): void
    {
        $user = $this->person();
        $this->actingAs($user)->get(route('site.progress'))->assertSee('معدّلك بيطلع بعد 3 أيام')->assertSee('سجّل شو بتاكل 3 أيام');
        $this->ate($user, '2026-11-25', 900);
        $this->get(route('site.progress'))->assertSee('سجّلت يوم، باقي يومين');
        $this->ate($user, '2026-11-24', 900);
        $this->get(route('site.progress'))->assertSee('سجّلت يومين، باقي يوم');
        $this->ate($user, '2026-11-23', 900);
        $this->get(route('site.progress'))->assertSee('خلّصت 3 أيام');
        $this->ate($user, '2026-11-22', 900);
        $this->get(route('site.progress'))->assertDontSee('معدّلك بيطلع بعد')->assertSee('معدّلك باليوم');
    }

    public function test_one_week_at_a_time_as_far_as_the_first_meal(): void
    {
        $user = $this->person();
        $this->ate($user, '2026-11-10', 1500);
        $this->ate($user, '2026-11-25', 1500);

        $now = $this->actingAs($user)->progress();
        $this->assertSame('2026-11-14', $now->previousWeek->toDateString());
        $this->assertNull($now->nextWeek);
        $this->get(route('site.progress', ['date' => '2026-11-14']))->assertSee('الأسبوع الماضي');

        $first = $this->progress(['date' => '2026-11-10']);
        $this->assertSame(['2026-11-07', '2026-11-13'], [$first->days[0]['date']->toDateString(), $first->days[6]['date']->toDateString()]);
        $this->assertNull($first->previousWeek);
        $this->assertSame('2026-11-14', $first->nextWeek->toDateString());

        foreach (['2027-01-01', 'x', '2026-13-45'] as $odd) {
            $this->assertCount(7, $this->progress(['date' => $odd])->days);
        }
    }

    public function test_the_weighings_are_listed_newest_first(): void
    {
        $user = $this->person();
        $this->actingAs($user)->get(route('site.progress'))->assertSee('لسا ما سجّلت وزنك');
        foreach (['2026-10-20' => 72, '2026-10-27' => 71.5, '2026-11-03' => 71.8, '2026-11-10' => 71, '2026-11-17' => 70.6] as $day => $kg) {
            DB::table('weight_logs')->insert(['user_id' => $user->id, 'weighed_on' => $day, 'weight_kg' => $kg]);
        }
        $this->get(route('site.progress'))
            ->assertSeeInOrder(['17 تشرين التاني', '70.6', 'نزلت', '0.4', '3 تشرين التاني', '71.8', 'زدت', '0.3', 'كل الوزنات', '20 تشرين الأول', '72']);
    }

    public function test_without_a_profile_the_week_shows_what_was_eaten_alone(): void
    {
        $user = User::factory()->create();
        foreach (['2026-11-21', '2026-11-22', '2026-11-23'] as $day) {
            $this->ate($user, $day, 1500);
        }
        $this->actingAs($user)->get(route('site.progress'))->assertOk()->assertSee('1,500')->assertDontSee('ns-prog__legend', false);
        $this->assertDatabaseCount('daily_needs', 0);
    }

    public function test_the_page_reads_the_same_number_of_queries_whatever_was_eaten(): void
    {
        $user = $this->person();
        $this->ate($user, '2026-11-21', 500);
        $this->actingAs($user)->get(route('site.progress'))->assertOk();
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('site.progress'))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $few = $count();
        foreach (range(21, 25) as $day) {
            $this->ate($user, "2026-11-{$day}", 700);
            $this->ate($user, "2026-11-{$day}", 300);
        }
        $this->assertSame($few, $count());
    }

    public function test_the_sections_stand_under_the_sites_header_without_its_footer(): void
    {
        $this->actingAs($this->person());
        foreach (['site.daily', 'site.progress', 'site.food'] as $route) {
            $this->get(route($route))->assertOk()
                ->assertSeeInOrder(['ns-header', 'العودة إلى الرئيسية', 'ns-track__nav', 'اليوم', 'تقدّمي', 'المطاعم', 'سجّل'], false)
                ->assertDontSee('ns-foot__base', false);
        }
        $this->get(route('home'))->assertSee('ns-foot__base', false)->assertDontSee('ns-track__nav', false);
    }

    public function test_signing_in_opens_the_day_for_a_complete_profile_only(): void
    {
        $in = fn (User $user) => $this->post(route('site.login'), ['email' => $user->email, 'password' => 'x-secret-1']);

        $complete = $this->person();
        $in($complete)->assertRedirect(route('site.daily'));
        $this->post(route('site.logout'));

        // A page they were on their way to still comes first.
        $this->get(route('site.my-nutritionist'))->assertRedirect(route('site.login'));
        $in($complete)->assertRedirect(route('site.my-nutritionist'));
        $this->post(route('site.logout'));

        $in($this->person(['goal' => null, 'daily_life' => null]))->assertRedirect(route('home'));
        $this->post(route('site.logout'));

        $staff = $this->person();
        $staff->assignRole(Access::NUTRITIONIST);
        $in($staff)->assertRedirect(route('home'));
    }
}
