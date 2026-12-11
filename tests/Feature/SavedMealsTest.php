<?php

namespace Tests\Feature;

use App\Models\CalculatorSubscription;
use App\Models\MealLog;
use App\Models\SavedMeal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\KitchenRecipeFixtures;
use Tests\TestCase;

/**
 * "وجباتي" (stage 4, the owner's decisions 1a–5a): meals kept from the calculator with their
 * recipe, photo and last values; 3 free, 50 with the subscription; "أكلتها" with the kept values.
 * The meal: 280 g lentils (116 kcal/100 g) and 10 g oil (884), 2 servings → 206.6 kcal a serving.
 */
class SavedMealsTest extends TestCase
{
    use KitchenRecipeFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->setUpKitchenRecipe();
        Storage::fake('local');
    }

    private function person(): User
    {
        return User::forceCreate(['name' => 'سامر', 'email' => uniqid().'@example.com', 'password' => 'x-secret-1', 'is_active' => true, 'email_verified_at' => now()]);
    }

    private function meal(array $extra = []): array
    {
        return [
            'lines' => [
                ['record_id' => $this->lentils->id, 'unit_id' => $this->g->id, 'amount' => 280, 'after' => false],
                ['record_id' => $this->oil->id, 'unit_id' => $this->g->id, 'amount' => 10, 'after' => true],
            ],
            'servings' => 2,
            'weight_after' => 230,
            'name' => 'عدس عامر',
            ...$extra,
        ];
    }

    private function analysed(): ?int
    {
        // A subscriber's analysis goes to no trial (null).
        return $this->postJson(route('site.calculator.analyze'), $this->meal())->assertOk()->json('trials.trial');
    }

    private function save(array $extra = [])
    {
        return $this->postJson(route('site.my-meals.store'), $this->meal(['trial' => $this->analysed()] + $extra));
    }

    private function photo(): string
    {
        $image = imagecreatetruecolor(20, 20);
        ob_start();
        imagepng($image);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    public function test_a_meal_is_kept_with_values_the_server_worked_out(): void
    {
        $this->actingAs($this->person());

        $this->save(['photo' => $this->photo()])->assertOk()->assertJsonPath('message', 'انحفظت «عدس عامر» بوجباتي.');

        $meal = SavedMeal::sole();
        $this->assertSame('عدس عامر', $meal->name);
        $this->assertEqualsWithDelta(206.6, $meal->amount('energy_kcal'), 0.1);
        $this->assertSame(115.0, (float) $meal->serving_grams);
        $this->assertCount(2, $meal->recipe['lines']);
        Storage::disk('local')->assertExists($meal->photo_path);

        $this->get(route('site.my-meals'))->assertOk()->assertSee('عدس عامر')->assertDontSee('وصلت لـ');
        $this->get(route('site.my-meals.photo', $meal->id))->assertOk();
    }

    public function test_saving_needs_an_analysis_of_ones_own(): void
    {
        $this->actingAs($this->person());

        $this->postJson(route('site.my-meals.store'), $this->meal(['trial' => 999]))->assertStatus(422);
        $this->assertSame(0, SavedMeal::count());
    }

    public function test_three_free_then_the_subscription_keeps_fifty(): void
    {
        $user = $this->person();
        $this->actingAs($user);
        foreach (range(1, 3) as $i) {
            $this->save()->assertOk();
        }
        $this->save()->assertStatus(422)->assertJsonPath('full', true);
        $this->assertSame(3, SavedMeal::count());

        CalculatorSubscription::forceCreate(['user_id' => $user->id, 'status' => 'active', 'starts_at' => now(), 'ends_at' => now()->addDays(30)]);
        $this->save()->assertOk();
        $this->assertSame(4, SavedMeal::count());
    }

    public function test_saving_again_updates_the_meal_and_its_photo(): void
    {
        $this->actingAs($this->person());
        $id = $this->save(['photo' => $this->photo()])->json('id');
        $old = SavedMeal::find($id)->photo_path;

        $this->save(['saved' => $id, 'name' => 'عدس بلا زيت', 'keep_photo' => true])->assertOk();
        $this->assertSame(1, SavedMeal::count());
        $this->assertSame('عدس بلا زيت', SavedMeal::find($id)->name);
        $this->assertSame($old, SavedMeal::find($id)->photo_path);

        $this->save(['saved' => $id, 'keep_photo' => false])->assertOk();
        $this->assertNull(SavedMeal::find($id)->photo_path);
        Storage::disk('local')->assertMissing($old);
    }

    public function test_opening_a_kept_meal_shows_its_last_values_for_free(): void
    {
        $this->actingAs($this->person());
        $id = $this->save()->json('id');

        $this->get(route('site.calculator', ['meal' => $id]))->assertOk()
            ->assertSee('آخر مرة حسبتها')->assertSee('207')->assertSee('من وجباتي:');
    }

    public function test_ate_it_logs_the_kept_values(): void
    {
        $user = $this->person();
        $this->actingAs($user);
        $id = $this->save()->json('id');

        $this->post(route('site.my-meals.eaten', $id), ['amount' => 0.5, 'meal_type' => 'lunch'])
            ->assertRedirect(route('site.daily'));

        $entry = MealLog::sole();
        $this->assertSame('عدس عامر', $entry->name);
        $this->assertNull($entry->product_id);
        $this->assertEqualsWithDelta(103.3, (float) $entry->energy_kcal, 0.1);
    }

    public function test_nobody_else_opens_deletes_or_logs_a_kept_meal(): void
    {
        $this->actingAs($this->person());
        $id = $this->save(['photo' => $this->photo()])->json('id');

        $this->actingAs($this->person());
        $this->get(route('site.calculator', ['meal' => $id]))->assertNotFound();
        $this->get(route('site.my-meals.photo', $id))->assertNotFound();
        $this->post(route('site.my-meals.eaten', $id), ['amount' => 1, 'meal_type' => 'lunch'])->assertNotFound();
        $this->delete(route('site.my-meals.destroy', $id))->assertNotFound();
        $this->assertSame(1, SavedMeal::count());
    }

    public function test_deleting_takes_the_photo_too(): void
    {
        $this->actingAs($this->person());
        $id = $this->save(['photo' => $this->photo()])->json('id');
        $path = SavedMeal::find($id)->photo_path;

        $this->delete(route('site.my-meals.destroy', $id))->assertRedirect();
        $this->assertSame(0, SavedMeal::count());
        Storage::disk('local')->assertMissing($path);
    }

    public function test_a_photo_that_is_not_a_picture_is_refused(): void
    {
        $this->actingAs($this->person());

        $this->save(['photo' => 'data:image/png;base64,'.base64_encode('not an image')])->assertStatus(422);
        $this->assertSame(0, SavedMeal::count());
    }
}
