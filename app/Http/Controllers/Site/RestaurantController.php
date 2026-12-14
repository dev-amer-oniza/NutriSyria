<?php

namespace App\Http\Controllers\Site;

use App\Enums\BrandKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Restaurants\RestaurantSearchRequest;
use App\Services\Site\MenuView;
use App\Services\Site\RestaurantDirectory;
use App\Support\Site\Pages;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The restaurants and brands on the site, and one of them with its details and menu. */
class RestaurantController extends Controller
{
    public function index(RestaurantSearchRequest $request, RestaurantDirectory $restaurants): View
    {
        return view('site.pages.restaurants.index', [
            'page' => Pages::of($restaurants->all($request->search(), $request->deliveryOnly(), kind: $request->kind()), $request),
            'search' => $request->search(),
            'deliveryOnly' => $request->deliveryOnly(),
            'kind' => $request->kind(),
            'kinds' => BrandKind::cases(),
        ]);
    }

    public function show(Request $request, string $restaurant, RestaurantDirectory $restaurants, MenuView $menus): View|RedirectResponse
    {
        $facts = ctype_digit($restaurant) ? $restaurants->find((int) $restaurant) : $restaurants->findBySlug($restaurant);
        abort_if($facts === null, 404);

        // One address a page: an id one goes on to the English name, when there is one.
        if ($facts->slug !== null && $facts->slug !== $restaurant) {
            $query = $request->getQueryString();

            return redirect()->to($facts->url().($query ? '?'.$query : ''), 301);
        }
        $menu = $menus->for($facts->id, $request->user());

        return view('site.pages.restaurants.show', [
            'restaurant' => $facts,
            'sections' => $menu['sections'],
            'pending' => $menu['pending'],
        ]);
    }
}
