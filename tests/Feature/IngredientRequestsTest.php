<?php

namespace Tests\Feature;

use App\Auth\Access;
use App\Enums\FoodRequestStatus;
use App\Filament\Clusters\ImportReview\Resources\IngredientRequests\IngredientRequestResource;
use App\Models\IngredientRequest;
use App\Models\User;
use App\Services\Calculator\IngredientRequests;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\KitchenRecipeFixtures;
use Tests\TestCase;

/**
 * "ما لقيت المكوّن؟" in the meal calculator: sent to the admins, answered together for the same
 * ingredient, and everyone who asked hears in the site bell.
 */
class IngredientRequestsTest extends TestCase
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

    private function admin(): User
    {
        $admin = User::forceCreate(['name' => 'المدير', 'email' => uniqid().'@example.com', 'password' => 'x-secret-1', 'is_active' => true]);
        $admin->assignRole(Access::SUPER_ADMIN);

        return $admin;
    }

    public function test_a_person_asks_for_an_ingredient_and_the_admins_hear(): void
    {
        $admin = $this->admin();

        $this->actingAs($this->person())
            ->postJson(route('site.calculator.request'), ['ingredient' => '  حبة   البركة ', 'details' => 'بذور سودا'])
            ->assertOk()->assertJsonPath('message', fn ($m) => str_contains($m, 'حبة البركة'));

        $request = IngredientRequest::sole();
        $this->assertSame(['حبة البركة', 'بذور سودا', FoodRequestStatus::Pending], [$request->name, $request->details, $request->status]);
        $this->assertSame(1, $admin->notifications()->count());
    }

    public function test_a_guest_cannot_ask_and_a_name_is_needed(): void
    {
        $this->postJson(route('site.calculator.request'), ['ingredient' => 'سماق'])->assertUnauthorized();

        $this->actingAs($this->person())->postJson(route('site.calculator.request'), ['ingredient' => ''])
            ->assertStatus(422)->assertJsonPath('errors.ingredient.0', 'اكتب اسم المكوّن.');
        $this->assertSame(0, IngredientRequest::count());
    }

    public function test_added_answers_everyone_who_asked_for_the_same_ingredient(): void
    {
        $requests = app(IngredientRequests::class);
        [$one, $two, $other] = [$this->person(), $this->person(), $this->person()];
        $first = $requests->request($one, 'حبّة البركة', null);
        $requests->request($two, 'حبة البركه', null); // the same, spelt another way
        $requests->request($other, 'سماق', null);

        $this->assertSame(2, $requests->resolve($first, $this->lentils->id, $this->admin()));

        $this->assertSame(1, $one->notifications()->count());
        $this->assertSame(1, $two->notifications()->count());
        $this->assertSame(0, $other->notifications()->count());
        $this->assertStringContainsString('عدس', $one->notifications()->first()->data['title']);
        $this->assertSame(1, $requests->pendingCount());
    }

    public function test_only_an_ingredient_the_calculator_offers_can_answer_a_request(): void
    {
        $requests = app(IngredientRequests::class);
        $asked = $requests->request($this->person(), 'سمنة', null);
        $pending = $this->record('سمنة', ['fat_g' => 99], status: 'pending_review');

        $this->expectException(\InvalidArgumentException::class);
        $requests->resolve($asked, $pending->id, $this->admin());
    }

    public function test_dismissed_tells_them_why(): void
    {
        $requests = app(IngredientRequests::class);
        $person = $this->person();
        $requests->dismiss($requests->request($person, 'سماق', null), $this->admin(), 'غير متوفر بمصادرنا بعد');

        $this->assertSame('غير متوفر بمصادرنا بعد', $person->notifications()->first()->data['body']);
    }

    public function test_the_admin_sees_the_list(): void
    {
        $this->signInAs(Access::SUPER_ADMIN);
        app(IngredientRequests::class)->request($this->person(), 'سماق', 'حامض');

        $this->get(IngredientRequestResource::getUrl())->assertOk()->assertSee('مكوّنات مطلوبة')->assertSee('سماق');
    }

    public function test_no_one_else_sees_the_list(): void
    {
        $this->signInAs(Access::REVIEWER);

        $this->get(IngredientRequestResource::getUrl())->assertForbidden();
    }
}
