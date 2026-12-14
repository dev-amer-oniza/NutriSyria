<?php

namespace Tests\Feature;

use App\Auth\Access;
use App\Filament\Clusters\Brands\Resources\Brands\Pages\EditBrand;
use App\Models\Brand;
use App\Services\Brands\BrandQr;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Every restaurant's QR code opens its page on the site (the owner's decisions 1a 2a 3a). */
class BrandQrTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_code_holds_the_short_address_built_from_app_url(): void
    {
        config(['app.url' => 'https://nutrisyria.example/']);
        $brand = Brand::create(['name' => 'بيت المجدرة']);
        $qr = app(BrandQr::class);

        $this->assertSame('https://nutrisyria.example/r/'.$brand->id, $qr->url($brand));
        $this->assertStringStartsWith('<svg', $qr->svg($brand));
        $this->assertStringContainsString('#0f3d32', $qr->svg($brand));
    }

    public function test_a_scan_opens_the_restaurant_page(): void
    {
        $brand = Brand::create(['name' => 'بيت المجدرة']);

        $this->get('/r/'.$brand->id)->assertRedirect(route('site.brands.show', $brand->id));
        $this->assertNull($brand->fresh()->slug);
        $this->followingRedirects()->get('/r/'.$brand->id)->assertOk()->assertSee('بيت المجدرة');
    }

    public function test_a_stopped_or_unknown_restaurant_ends_at_404(): void
    {
        $brand = Brand::create(['name' => 'بيت المجدرة']);
        $brand->forceFill(['is_active' => false])->save();

        $this->followingRedirects()->get('/r/'.$brand->id)->assertNotFound();
        $this->followingRedirects()->get('/r/99999')->assertNotFound();
    }

    public function test_the_owner_gets_the_card_and_the_svg_of_their_restaurant_only(): void
    {
        $mine = Brand::create(['name' => 'بيت المجدرة']);
        $other = Brand::create(['name' => 'مطعم غيره']);
        $this->signInAs(Access::BRAND_OWNER)->brands()->attach($mine->id);

        $this->get(route('brands.qr.card', $mine))->assertOk()
            ->assertSee('بيت المجدرة')->assertSee('اطبع البطاقة')->assertSee('<svg', false);
        $this->get(route('brands.qr.svg', $mine))->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml')
            ->assertHeader('Content-Disposition', 'attachment; filename="nutrisyria-qr-'.$mine->id.'.svg"');

        $this->get(route('brands.qr.card', $other))->assertNotFound();
        $this->get(route('brands.qr.svg', $other))->assertNotFound();
    }

    public function test_guests_and_the_platform_kitchen_get_no_card(): void
    {
        $brand = Brand::create(['name' => 'بيت المجدرة']);
        $this->get(route('brands.qr.card', $brand))->assertRedirect();

        $this->signInAs();
        $this->get(route('brands.qr.card', $brand))->assertOk();
        $this->get(route('brands.qr.card', Brand::platform()))->assertNotFound();
    }

    public function test_the_restaurant_page_in_the_panel_shows_the_code(): void
    {
        $brand = Brand::create(['name' => 'بيت المجدرة']);
        $this->signInAs(Access::BRAND_OWNER)->brands()->attach($brand->id);

        Livewire::test(EditBrand::class, ['record' => $brand->getKey()])
            ->assertActionVisible('qr')
            ->mountAction('qr')
            ->assertActionMounted('qr');

        $view = view('filament.clusters.brands.components.brand-qr', [
            'svg' => app(BrandQr::class)->svg($brand, 320),
            'url' => app(BrandQr::class)->url($brand),
            'page' => app(BrandQr::class)->pageUrl($brand),
        ])->render();
        $this->assertStringContainsString('/r/'.$brand->id, $view);
    }
}
