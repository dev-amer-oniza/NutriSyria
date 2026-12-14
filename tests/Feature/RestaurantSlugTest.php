<?php

namespace Tests\Feature;

use App\Auth\Access;
use App\Filament\Clusters\Brands\Resources\Brands\Pages\EditBrand;
use App\Models\Brand;
use App\Support\Site\RestaurantSlug;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** A restaurant's page has an English name in its address; the QR code keeps /r/{id} (the owner's decision a). */
class RestaurantSlugTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_latin_name_gives_the_address_and_an_arabic_one_waits_for_the_admin(): void
    {
        $this->assertSame('grala-homemade', Brand::create(['name' => 'Grala homemade'])->slug);
        $this->assertSame('grala-homemade-2', Brand::create(['name' => 'Grala Homemade'])->slug);
        $this->assertNull(Brand::create(['name' => 'بيت المجدرة'])->slug);

        $this->assertTrue(RestaurantSlug::valid('grala-homemade'));
        $this->assertFalse(RestaurantSlug::valid('123'));
        $this->assertFalse(RestaurantSlug::valid('Grala'));
        $this->assertFalse(RestaurantSlug::valid('grala--home'));
    }

    public function test_the_page_answers_by_its_name_and_the_id_address_goes_on_to_it(): void
    {
        $brand = Brand::create(['name' => 'Grala homemade']);

        $this->get('/restaurants/grala-homemade')->assertOk()->assertSee('Grala homemade');
        $this->get('/restaurants/'.$brand->id.'?x=1')->assertStatus(301)
            ->assertRedirect(url('/restaurants/grala-homemade?x=1'));
        $this->get('/r/'.$brand->id)->assertRedirect(url('/restaurants/grala-homemade'));
        $this->get('/restaurants/no-such-place')->assertNotFound();

        $this->get(route('site.brands'))->assertSee('href="'.url('/restaurants/grala-homemade').'"', false);
    }

    public function test_a_stopped_restaurant_is_not_found_by_its_name_either(): void
    {
        $brand = Brand::create(['name' => 'Grala homemade']);
        $brand->forceFill(['is_active' => false])->save();

        $this->get('/restaurants/grala-homemade')->assertNotFound();
    }

    public function test_the_admin_chooses_it_and_it_must_be_free_and_well_formed(): void
    {
        Brand::create(['name' => 'Grala homemade']);
        $brand = Brand::create(['name' => 'بيت المجدرة']);
        $this->signInAs();

        foreach (['123', 'Bayt Mjadra', 'grala-homemade'] as $wrong) {
            Livewire::test(EditBrand::class, ['record' => $brand->getKey()])
                ->fillForm(['slug' => $wrong])
                ->call('save')
                ->assertHasFormErrors(['slug']);
        }

        Livewire::test(EditBrand::class, ['record' => $brand->getKey()])
            ->fillForm(['slug' => 'bayt-al-mjadra'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('bayt-al-mjadra', $brand->fresh()->slug);

        $this->get(route('brands.qr.card', $brand))->assertSee('/restaurants/bayt-al-mjadra');
    }

    public function test_the_owner_neither_sees_nor_changes_it(): void
    {
        $brand = Brand::create(['name' => 'Grala homemade']);
        $this->signInAs(Access::BRAND_OWNER)->brands()->attach($brand->id);

        Livewire::test(EditBrand::class, ['record' => $brand->getKey()])
            ->assertFormFieldIsHidden('slug')
            ->fillForm(['slug' => 'other-name'])
            ->call('save');
        $this->assertSame('grala-homemade', $brand->fresh()->slug);
    }
}
