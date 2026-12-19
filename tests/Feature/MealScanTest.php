<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\KitchenRecipeFixtures;
use Tests\TestCase;

/**
 * "صوّر واكتب شو أكلت": the words (and photo) go to Gemini with our pantry; only our approved
 * ingredients come back as lines, the rest by name; a day's allowance; the same words answer
 * from the cache. Gemini is faked: no key, no network in tests.
 */
class MealScanTest extends TestCase
{
    use KitchenRecipeFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->setUpKitchenRecipe();
        config(['services.gemini.key' => 'test-key', 'services.gemini.model' => 'gemini-test']);
    }

    private function person(): User
    {
        return User::forceCreate(['name' => 'سامر', 'email' => uniqid().'@example.com', 'password' => 'x-secret-1', 'is_active' => true, 'email_verified_at' => now()]);
    }

    private function answer(array $answer): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode($answer, JSON_UNESCAPED_UNICODE)]]], 'finishReason' => 'STOP']],
        ])]);
    }

    public function test_the_words_fill_our_lines_and_what_we_lack_comes_back_by_name(): void
    {
        $this->answer(['dish' => 'مجدرة', 'size' => 'normal', 'lines' => [
            ['key' => 'r'.$this->lentils->id, 'name' => 'عدس', 'grams' => 200, 'after' => false],
            ['key' => 'r'.$this->oil->id, 'name' => 'زيت زيتون', 'grams' => 15, 'after' => true],
            ['key' => 'none', 'name' => 'فريكة', 'grams' => 100, 'after' => false],
        ]]);

        $this->actingAs($this->person())
            ->postJson(route('site.calculator.scan'), ['description' => 'صحن مجدرة مع زيت على الوجه'])
            ->assertOk()
            ->assertJsonPath('dish', 'مجدرة')
            ->assertJsonPath('lines.0.record_id', $this->lentils->id)
            ->assertJsonPath('lines.0.amount', 200)
            ->assertJsonPath('lines.1.fat', true)
            ->assertJsonPath('missing', ['فريكة']);

        Http::assertSent(function (Request $request) {
            $body = $request->data();

            return $request->hasHeader('x-goog-api-key', 'test-key')
                && ! str_contains($request->url(), 'test-key')                       // never in the address
                && str_contains($request->url(), 'models/gemini-test:generateContent')
                && str_contains($body['contents'][0]['parts'][0]['text'], 'r'.$this->lentils->id.' = عدس')  // our pantry goes with it
                && in_array('r'.$this->oil->id, $body['generationConfig']['responseSchema']['properties']['lines']['items']['properties']['key']['enum'], true);
        });
        $this->assertSame(1, DB::table('meal_scans')->count());
    }

    public function test_the_photo_goes_inline_and_the_same_words_answer_from_the_cache(): void
    {
        $this->answer(['dish' => 'عدس', 'size' => 'large', 'lines' => [['key' => 'r'.$this->lentils->id, 'name' => 'عدس', 'grams' => 250, 'after' => false]]]);
        $png = 'data:image/png;base64,'.base64_encode(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
        $user = $this->person();

        $this->actingAs($user)->postJson(route('site.calculator.scan'), ['description' => 'عدس', 'photo' => $png])
            ->assertOk()->assertJsonPath('size', 'large');
        $this->actingAs($user)->postJson(route('site.calculator.scan'), ['description' => 'عدس', 'photo' => $png])->assertOk();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => ($r->data()['contents'][0]['parts'][0]['inlineData']['mimeType'] ?? null) === 'image/png');
    }

    public function test_nothing_to_go_on_a_broken_photo_and_a_guest_are_refused(): void
    {
        Http::fake();
        $this->postJson(route('site.calculator.scan'), ['description' => 'عدس'])->assertUnauthorized();

        $user = $this->person();
        $this->actingAs($user)->postJson(route('site.calculator.scan'), ['description' => '  '])
            ->assertUnprocessable()->assertJsonValidationErrors('description');
        $this->actingAs($user)->postJson(route('site.calculator.scan'), ['photo' => 'data:image/png;base64,'.base64_encode('not an image')])
            ->assertUnprocessable()->assertJsonValidationErrors('photo');
        Http::assertNothingSent();
    }

    public function test_a_day_allows_a_few_and_then_says_so(): void
    {
        config(['site.calculator.scan.per_day' => 1]);
        $this->answer(['dish' => 'عدس', 'size' => 'normal', 'lines' => [['key' => 'r'.$this->lentils->id, 'name' => 'عدس', 'grams' => 200, 'after' => false]]]);
        $user = $this->person();

        $this->actingAs($user)->postJson(route('site.calculator.scan'), ['description' => 'عدس'])->assertOk();
        $this->actingAs($user)->postJson(route('site.calculator.scan'), ['description' => 'عدس بزيت'])
            ->assertUnprocessable()->assertJsonPath('message', fn (string $m) => str_contains($m, 'خلصت تعبئاتك لليوم'));
    }

    public function test_the_card_shows_only_once_the_key_is_set(): void
    {
        $this->get(route('site.calculator'))->assertOk()->assertSee('صوّر صحنك واكتب شو فيه');
        config(['services.gemini.key' => null]);
        $this->get(route('site.calculator'))->assertOk()->assertDontSee('صوّر صحنك واكتب شو فيه');
    }
}
