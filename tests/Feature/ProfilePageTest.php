<?php

namespace Tests\Feature;

use App\Enums\Goal;
use App\Http\Middleware\EnsureProfileUnlocked;
use App\Models\User;
use App\Models\WeightLog;
use App\Services\Consultations\ConsultationService;
use App\Services\Nutrition\ProfileView;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\ConsultationFixtures;
use Tests\TestCase;

/**
 * "ملفي": what each goal makes of the day before it is saved, a question a line, what became of the
 * needs after each change, "تراجع", and who is sent elsewhere. The numbers are the example worked out by
 * hand (24 years, 170 cm, 70 kg, home, walking twice an hour): 2,339 to keep, 1,839 lose, 2,639 gain.
 */
class ProfilePageTest extends TestCase
{
    use ConsultationFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();
        $this->travelTo(CarbonImmutable::parse('2026-12-22 12:00', 'Asia/Damascus'));
    }

    private function person(array $profile = []): User
    {
        $user = User::forceCreate(['name' => 'سامر', 'email' => uniqid().'@example.com', 'password' => 'x-secret-1', 'is_active' => true, 'email_verified_at' => now()]);
        $user->profile()->create($profile + [
            'sex' => 'male', 'birth_year' => 2002, 'height_cm' => 170, 'weight_kg' => 70, 'daily_life' => 'home',
            'exercises' => [['type' => 'walk', 'times' => 2, 'minutes' => 60]], 'goal' => 'lose', 'completed_at' => now(),
        ]);
        $this->actingAs($user);

        return $user;
    }

    /** @return array<string, mixed> */
    private function data(User $user): array
    {
        $this->app->forgetScopedInstances();

        return $this->app->make(ProfileView::class)->for($user->fresh());
    }

    public function test_every_goal_shows_what_it_makes_of_the_day_before_it_is_saved(): void
    {
        $goals = $this->data($user = $this->person())['goals'];

        $this->assertSame([1839, 2339, 2639], array_column($goals, 'kcal'));
        $this->assertSame(['protein' => 112, 'carbs' => 210, 'fat' => 61], $goals['lose']['grams']);
        $this->assertSame(['protein' => 84, 'carbs' => 325, 'fat' => 78], $goals['maintain']['grams']);
        $this->assertSame(['protein' => 112, 'carbs' => 350, 'fat' => 88], $goals['gain']['grams']);
        $this->assertStringContainsString('ضمن الطبيعي', $goals['lose']['notes'][0]);
        $this->assertSame([], $goals['maintain']['notes']);

        // The weight to head for: down to the healthy one, up by 30 kg at most; none when keeping it.
        $healthy = (float) $user->profile->bmi()->healthyMinKg;
        $this->assertEquals(['low' => $healthy, 'high' => 69.5, 'first' => 66], $goals['lose']['weights']);
        $this->assertEquals(['low' => 70.5, 'high' => 100, 'first' => 74], $goals['gain']['weights']);
        $this->assertNull($goals['maintain']['weights']);
        $this->assertSame(Goal::Lose, $user->profile->fresh()->goal);

        $this->get(route('site.profile'))->assertOk()
            ->assertSee('>1,839</b>', false)->assertSee('ذكر، 24 سنة')->assertSee('170 سم')->assertSee('70 كغ')
            ->assertSee('مشي عادي، يومين بالأسبوع')
            ->assertSeeInOrder(['اليوم', 'تقدّمي', 'المطاعم', 'ملفي']);
    }

    public function test_the_limits_are_short_and_the_steps_add_up_to_the_need(): void
    {
        $view = $this->data($this->person());

        // 14 g a 1000 kcal, 2000 mg, and 10% of 1,839 kcal at 9 and 4 kcal a gram.
        $this->assertSame(['26 غ وفوق', 'تحت 2,000 ملغ', 'تحت 20 غ', 'حوالي 46 غ'], array_column($view['limits'], 'text'));
        $this->assertSame(1839, array_sum(array_column($view['steps'], 'kcal')));
        $this->assertSame([1648, -500], [$view['steps'][0]['kcal'], $view['steps'][3]['kcal']]);
        $this->get(route('site.profile'))->assertSee('كيف حسبناها؟')->assertSee('1.6 غ لكل كغ من وزنك');
    }

    public function test_changing_the_goal_says_the_difference_and_can_be_taken_back(): void
    {
        $user = $this->person(['goal_weight_kg' => 65]);
        $user->profile->forceFill(['goal_weight_kg' => 65, 'goal_start_kg' => 72])->save();

        $this->post(route('site.profile.goal'), ['goal' => 'maintain', 'goal_weight_kg' => '65'])
            ->assertRedirect(route('site.profile'))
            ->assertSessionHas('status', 'حفظنا هدفك، وصار احتياجك 2,339 سعرة بدل 1,839.')
            ->assertSessionHas('undo');
        $profile = $user->profile->fresh();
        $this->assertSame([Goal::Maintain, null, null], [$profile->goal, $profile->goal_weight_kg, $profile->goal_start_kg]);

        $this->post(route('site.profile.undo'))->assertSessionHas('status', 'رجّعنا كل شي متل ما كان.');
        $profile = $user->profile->fresh();
        $this->assertSame([Goal::Lose, 65.0, 72.0], [$profile->goal, $profile->goal_weight_kg, $profile->goal_start_kg]);

        // Once only.
        $this->post(route('site.profile.undo'))->assertSessionHas('error');
        $this->assertSame(Goal::Lose, $user->profile->fresh()->goal);
    }

    public function test_the_goal_weight_must_agree_with_the_goal_sent_with_it(): void
    {
        $user = $this->person();
        $send = fn (array $data) => $this->postJson(route('site.profile.goal'), $data);

        $send(['goal' => 'gain', 'goal_weight_kg' => '65'])->assertJsonValidationErrorFor('goal_weight_kg');
        $send(['goal' => 'lose', 'goal_weight_kg' => '75'])->assertJsonValidationErrorFor('goal_weight_kg');
        $send(['goal' => 'lose', 'goal_weight_kg' => '40'])->assertJsonValidationErrorFor('goal_weight_kg');
        $send(['goal' => 'fly'])->assertJsonValidationErrorFor('goal');
        $this->assertSame(Goal::Lose, $user->profile->fresh()->goal);

        // The weight alone changes no need, and does not say it did.
        $this->post(route('site.profile.goal'), ['goal' => 'lose', 'goal_weight_kg' => '66'])
            ->assertSessionHas('status', 'حفظنا وزن الهدف.');
        $this->assertSame([66.0, 70.0], [$user->profile->fresh()->goal_weight_kg, $user->profile->fresh()->goal_start_kg]);
    }

    public function test_each_line_saves_its_own_answer_only(): void
    {
        $user = $this->person();
        $before = $user->profile->fresh()->getAttributes();

        $this->post(route('site.profile.body', 'height'), ['height_cm' => '١٧٥', 'weight_kg' => '40', 'goal' => 'gain'])
            ->assertSessionHas('status', 'حفظنا، وصار احتياجك 1,882 سعرة بدل 1,839.');
        $this->assertSame(['height_cm'], array_values(array_diff(array_keys(array_diff_assoc($user->profile->fresh()->getAttributes(), $before)), ['updated_at'])));
        $this->post(route('site.profile.undo'));

        $this->post(route('site.profile.body', 'who'), ['sex' => 'male', 'birth_year' => '2002'])
            ->assertSessionHas('status', 'حفظنا، واحتياجك ما تغيّر.');
        $this->postJson(route('site.profile.body', 'height'), ['height_cm' => '17'])->assertJsonValidationErrorFor('height_cm');
        $this->post('/account/profile/body/weight', ['weight_kg' => 50])->assertNotFound();

        // The day keeps the sport, and the sport keeps the day.
        $this->post(route('site.profile.activity', 'day'), ['daily_life' => 'seated', 'work_days' => '3']);
        $profile = $user->profile->fresh();
        $this->assertSame(['seated', 3, 'walk', Goal::Lose], [$profile->daily_life->value, $profile->work_days, $profile->exercises[0]['type'], $profile->goal]);
        $this->postJson(route('site.profile.activity', 'day'), ['daily_life' => 'seated'])->assertJsonValidationErrorFor('work_days');

        $this->post(route('site.profile.activity', 'sport'), ['training_days' => '3', 'sports' => ['weights', 'cardio'],
            'sport_days' => ['weights' => '3', 'cardio' => '3'], 'sport_minutes' => ['weights' => '60', 'cardio' => '15']]);
        $profile = $user->profile->fresh();
        $this->assertSame(['seated', 3, 2, 3], [$profile->daily_life->value, $profile->work_days, count($profile->exercises), $profile->training_days]);
        $this->post(route('site.profile.undo'));
        $this->assertSame([['type' => 'walk', 'times' => 2, 'minutes' => 60]], $user->profile->fresh()->exercises);

        $this->post(route('site.profile.activity', 'sport'), ['training_days' => '0']);
        $this->assertNull($user->profile->fresh()->exercises);
        $this->get(route('site.profile'))->assertSee('بلا رياضة');
    }

    public function test_the_weight_is_todays_weighing_and_goes_back_with_it(): void
    {
        $user = $this->person();

        $this->post(route('site.profile.weight'), ['weight_kg' => '69'])
            ->assertSessionHas('status', fn (string $text) => str_starts_with($text, 'سجّلنا وزنك، وصار احتياجك') && str_ends_with($text, 'بدل 1,839.'));
        $this->post(route('site.profile.weight'), ['weight_kg' => '68']);
        $this->assertSame([68.0, 68.0], [(float) WeightLog::sole()->weight_kg, $user->profile->fresh()->weight_kg]);

        // Back to the weighing before it; and a first weighing goes away.
        $this->post(route('site.profile.undo'));
        $this->assertSame([69.0, 69.0], [(float) WeightLog::sole()->weight_kg, $user->profile->fresh()->weight_kg]);

        WeightLog::query()->delete();
        $this->post(route('site.profile.weight'), ['weight_kg' => '71']);
        $this->post(route('site.profile.undo'));
        $this->assertSame(0, WeightLog::count());
    }

    public function test_allergies_need_consent_and_deleting_them_has_no_way_back(): void
    {
        $user = $this->person();

        $this->postJson(route('site.profile.allergies'), ['allergies' => ['sesame']])->assertJsonValidationErrorFor('consent');
        $this->post(route('site.profile.allergies'), ['allergies' => ['sesame'], 'consent' => '1'])
            ->assertSessionHas('status', 'حفظنا حساسيتك، ورح ننبّهك بالوجبات اللي فيها.');
        $this->get(route('site.profile'))->assertSee('منحذّرك بكل وجبة فيها شي منها.');

        $this->post(route('site.profile.allergies'), ['allergies' => []]);
        $this->assertStringNotContainsString('sesame', json_encode(session('profile.undo')), 'kept as stored: encrypted');
        $this->post(route('site.profile.undo'));
        $this->assertSame(['sesame'], $user->profile->fresh()->allergies);

        $this->post(route('site.profile.allergies'), ['allergies' => ['eggs'], 'consent' => '1']);
        $this->delete(route('site.health.destroy'))->assertRedirect(route('site.profile'))->assertSessionMissing('undo');
        $this->assertNull(session('profile.undo'));
        $this->post(route('site.profile.undo'))->assertSessionHas('error');
        $this->assertNull($user->profile->fresh()->allergies);
        $this->assertNull($user->profile->fresh()->health_consent_at);
    }

    public function test_past_days_keep_the_need_they_had(): void
    {
        $this->person();
        $this->get(route('site.profile'));
        $this->travel(1)->days();
        $this->followingRedirects()->post(route('site.profile.goal'), ['goal' => 'maintain'])->assertOk();

        $this->assertEquals([1839, 2339], DB::table('daily_needs')->orderBy('since')->pluck('energy_kcal')->all());
    }

    public function test_an_unfinished_profile_says_what_is_left(): void
    {
        $user = $this->person(['daily_life' => null, 'exercises' => null, 'goal' => null, 'completed_at' => null]);
        $this->get(route('site.profile'))->assertOk()
            ->assertSee('باقي خطوة وحدة لتعرف احتياجك')->assertSee(route('site.onboarding.show', 'activity'))
            ->assertSee('170 سم')->assertDontSee('حدودك باليوم')->assertDontSee('كيف بيكون يومك');
        $this->post(route('site.profile.body', 'height'), ['height_cm' => '175'])->assertSessionHas('status', 'حفظنا.');

        $user->profile->delete();
        $this->get(route('site.profile'))->assertOk()
            ->assertSee('خطوتين وبتعرف احتياجك')->assertSee(route('site.onboarding.show', 'body'))->assertDontSee('ما حدّدت حساسية');

        $this->person(['birth_year' => 2011]);
        $this->get(route('site.profile'))->assertOk()->assertSee('متاح من عمر 18 سنة')->assertDontSee('شو هدفك؟');
    }

    public function test_someone_with_a_nutritionist_keeps_their_page_and_the_lock(): void
    {
        $client = $this->client();
        $link = $this->pending($client, $by = $this->nutritionist());
        $this->actingAs($client);
        $this->get(route('site.profile'))->assertOk()->assertSee('ناطرين رده')->assertDontSee('بدك حدا يتابع معك؟');
        $this->get(route('site.criteria'))->assertRedirect(route('site.profile'));
        $this->post(route('site.profile.goal'), ['goal' => 'maintain'])->assertSessionHas('status');

        app(ConsultationService::class)->accept($by->user, $link);
        $before = $client->profile->fresh()->getAttributes();
        $this->get(route('site.profile'))->assertRedirect(route('site.criteria'));
        foreach ([['goal', ['goal' => 'gain']], ['weight', ['weight_kg' => 60]], ['allergies', []], ['undo', []], ['body/height', ['height_cm' => 150]], ['activity/sport', ['training_days' => 0]]] as [$path, $data]) {
            $this->post("/account/profile/{$path}", $data)->assertSessionHas('error', EnsureProfileUnlocked::MESSAGE);
        }
        $this->assertSame($before, $client->profile->fresh()->getAttributes());
        $this->assertSame(0, WeightLog::count());
        $this->get(route('site.criteria'))->assertOk()->assertDontSee('ضيفها');
    }

    public function test_a_guest_signs_in_first_and_the_page_costs_the_same_with_more_history(): void
    {
        $this->get(route('site.profile'))->assertRedirect(route('site.login'));

        $user = $this->person();
        $this->get(route('site.profile'));
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('site.profile'))->assertOk();

            return count(DB::getQueryLog());
        };
        $few = $count();
        foreach (range(1, 20) as $i) {
            WeightLog::query()->insert(['user_id' => $user->id, 'weighed_on' => now()->subDays($i)->toDateString(), 'weight_kg' => 70, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->assertSame($few, $count());
        $this->assertLessThan(20, $few);
    }
}
