<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Services\Brands\BrandQr;
use App\Services\Site\RestaurantDirectory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/**
 * A restaurant's QR code: the scan itself (public), and for whoever runs the restaurant the
 * code as an SVG and a card to print (BrandQr; anyone else gets 404).
 */
class BrandQrController extends Controller
{
    /** A scan: on to the restaurant's page (by its English name when it has one); a stopped or unknown one ends at 404 there. */
    public function scan(int $restaurant, RestaurantDirectory $restaurants): RedirectResponse
    {
        return redirect()->to($restaurants->find($restaurant)?->url() ?? route('site.brands.show', $restaurant));
    }

    public function download(Request $request, Brand $brand, BrandQr $qr): Response
    {
        $this->authorizeQr($request, $brand);

        return response($qr->svg($brand, 1024), 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'attachment; filename="'.$qr->fileName($brand).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function card(Request $request, Brand $brand, BrandQr $qr): View
    {
        $this->authorizeQr($request, $brand);

        return view('filament.qr-card', [
            'brand' => $brand,
            'logo' => $brand->logo ? Storage::disk('public')->url($brand->logo) : null,
            'svg' => $qr->svg($brand, 480, BrandQr::CREAM),
            'url' => $qr->pageUrl($brand),
        ]);
    }

    private function authorizeQr(Request $request, Brand $brand): void
    {
        abort_unless($request->user()?->can('qr', $brand), 404);
    }
}
