<?php

namespace Tests\Feature;

use App\Auth\Access;
use App\Models\CalculatorTrial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\Concerns\KitchenRecipeFixtures;
use Tests\TestCase;

/**
 * The meal calculator's free trials (the owner's decisions): 5 trials, each one analysis and up
 * to 3 edits, counted on the server; the page names the trial its last analysis went to.
 */
class CalculatorTrialsTest extends TestCase
{
    use KitchenRecipeFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->setUpKitchenRecipe();
    }

    private function person(): User
    {
        return User::forceCreate(['name' => 'سامر', 'email' => uniqid().'@example.com', 'password' => 'x-secret-1', 'is_active' => true, 'email_verified_at' => now()]);
    }

    private function analyse(?int $trial = null)
    {
        return $this->postJson(route('site.calculator.analyze'), [
            'lines' => [['record_id' => $this->lentils->id, 'unit_id' => $this->g->id, 'amount' => 100]],
            'servings' => 1,
            'trial' => $trial,
        ]);
    }

    public function test_a_trial_is_one_analysis_and_three_edits(): void
    {
        $this->actingAs($this->person());

        $first = $this->analyse()->assertOk()->json('trials');
        $this->assertSame(['unlimited' => false, 'trials_left' => 4, 'edits_left' => 3], array_diff_key($first, ['trial' => 0]));

        $trial = $first['trial'];
        foreach ([2, 1, 0] as $left) {
            $this->assertSame($left, $this->analyse($trial)->assertOk()->json('trials.edits_left'));
        }

        // A fourth edit, however small: a new trial.
        $next = $this->analyse($trial)->assertOk()->json('trials');
        $this->assertNotSame($trial, $next['trial']);
        $this->assertSame([3, 3], [$next['trials_left'], $next['edits_left']]);
    }

    public function test_five_trials_then_the_calculator_offers_the_subscription(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class); // 21 analyses in a minute here
        $this->actingAs($this->person());

        $trial = null;
        for ($i = 0; $i < 20; $i++) {
            $trial = $this->analyse($trial)->assertOk()->json('trials.trial');
        }
        $this->assertSame(5, CalculatorTrial::count());

        $this->analyse($trial)->assertStatus(402)
            ->assertJsonPath('used_up', true)
            ->assertJsonPath('trials.trials_left', 0);
        $this->analyse()->assertStatus(402);
        $this->assertSame(5, CalculatorTrial::count());

        $this->get(route('site.calculator'))->assertOk()->assertSee('خلصت تجاربك المجانية');
    }

    public function test_someone_elses_trial_is_never_edited(): void
    {
        $this->actingAs($this->person());
        $theirs = $this->analyse()->json('trials.trial');

        $this->actingAs($this->person());
        $mine = $this->analyse($theirs)->assertOk()->json('trials');

        $this->assertNotSame($theirs, $mine['trial']);
        $this->assertSame(1, CalculatorTrial::query()->whereKey($theirs)->value('analyses'));
    }

    public function test_a_meal_that_cannot_be_analysed_costs_no_trial(): void
    {
        $this->actingAs($this->person());
        $pending = $this->record('سمنة', ['fat_g' => 99], status: 'pending_review');

        $this->postJson(route('site.calculator.analyze'), [
            'lines' => [['record_id' => $pending->id, 'unit_id' => $this->g->id, 'amount' => 10]], 'servings' => 1,
        ])->assertStatus(422);

        $this->assertSame(0, CalculatorTrial::count());
    }

    public function test_nutritionists_and_admins_have_no_limit(): void
    {
        foreach ([Access::NUTRITIONIST, Access::SUPER_ADMIN] as $role) {
            $this->signInAs($role);
            for ($i = 0; $i < 6; $i++) {
                $this->analyse()->assertOk()->assertJsonPath('trials.unlimited', true);
            }
        }

        $this->assertSame(0, CalculatorTrial::count());
    }

    public function test_the_page_says_how_many_trials_are_left(): void
    {
        $this->actingAs($this->person());
        $this->assertSame(5, $this->get(route('site.calculator'))->assertOk()->viewData('trials')->trialsLeft);

        $this->analyse();
        $this->assertSame(4, $this->get(route('site.calculator'))->viewData('trials')->trialsLeft);
    }
}
