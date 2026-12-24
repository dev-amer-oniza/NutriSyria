<?php

namespace App\Services\Site;

use App\Data\Nutrition\MealFacts;
use App\Data\Site\RestaurantFacts;
use App\Enums\BrandKind;
use App\Http\Requests\Auth\AuthFormRequest;
use App\Models\Brand;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Services\Import\ArabicNormalizer;
use App\Support\Site\OpeningHours;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

/**
 * The restaurants and brands (active, BrandKind) on the public site: the list with its search,
 * kind and "delivers" filters, one restaurant's details, and its products. Built once per catalog
 * version (PublicCatalogCache) in a fixed number of queries, whatever the number of brands.
 */
class RestaurantDirectory
{
    public function __construct(
        private readonly PublicCatalogCache $cache,
        private readonly MealCatalog $meals,
    ) {}

    /**
     * Restaurants with the most approved meals first, then by name.
     *
     * @return list<RestaurantFacts>
     */
    public function all(?string $search = null, bool $deliveryOnly = false, ?int $limit = null, ?BrandKind $kind = null): array
    {
        $restaurants = $this->cache->remember('restaurants', fn () => $this->build());

        if (filled($search)) {
            $term = ArabicNormalizer::normalize($search);
            $restaurants = array_filter($restaurants, fn (RestaurantFacts $r) => str_contains(ArabicNormalizer::normalize($r->name), $term));
        }
        if ($kind) {
            $restaurants = array_filter($restaurants, fn (RestaurantFacts $r) => $r->kind === $kind);
        }
        if ($deliveryOnly) {
            $restaurants = array_filter($restaurants, fn (RestaurantFacts $r) => $r->hasDelivery);
        }

        $restaurants = array_values($restaurants);

        return $limit ? array_slice($restaurants, 0, $limit) : $restaurants;
    }

    /** By its English name in the address (RestaurantSlug). */
    public function findBySlug(string $slug): ?RestaurantFacts
    {
        foreach ($this->all() as $restaurant) {
            if ($restaurant->slug === $slug) {
                return $restaurant;
            }
        }

        return null;
    }

    public function find(int $id): ?RestaurantFacts
    {
        foreach ($this->all() as $restaurant) {
            if ($restaurant->id === $id) {
                return $restaurant;
            }
        }

        return null;
    }

    /**
     * Every active product of a restaurant: the approved ones with their values, grouped in the
     * restaurant's menu sections in its order (the owner's decision 4a), and the rest by name only,
     * "values under review" (decision 2a). Meals without a section come last, under "أطباق أخرى";
     * a restaurant without sections gets one untitled group.
     *
     * @return array{meals: list<MealFacts>, sections: list<array{id: ?int, name: ?string, meals: list<MealFacts>}>, pending: list<array{id: int, name: string, description: ?string, image: ?string, price: ?int, category: ?string}>}
     */
    public function menu(int $brandId): array
    {
        $meals = $this->meals->ofBrand($brandId);
        $approved = array_map(fn (MealFacts $m) => $m->id, $meals);
        $categories = $this->cache->remember("restaurant.{$brandId}.categories", fn () => ProductCategory::query()
            ->where('brand_id', $brandId)
            ->menuOrder()
            ->pluck('name', 'id')
            ->all());

        $pending = $this->cache->remember("restaurant.{$brandId}.pending", fn () => Product::query()
            ->where('brand_id', $brandId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'description', 'img', 'price', 'category_id'])
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'description' => $p->description,
                'image' => $p->img ? Storage::disk('public')->url($p->img) : null,
                'price' => $p->price,
                'category_id' => $p->category_id,
            ])
            ->all());

        return [
            'meals' => $meals,
            'sections' => $this->sections($meals, $categories),
            'pending' => array_values(array_map(
                fn (array $p) => array_diff_key($p, ['category_id' => 0]) + ['category' => $categories[$p['category_id']] ?? null],
                array_filter($pending, fn (array $p) => ! in_array($p['id'], $approved, true)),
            )),
        ];
    }

    /**
     * @param  list<MealFacts>  $meals
     * @param  array<int, string>  $categories  id => name, in menu order
     * @return list<array{id: ?int, name: ?string, meals: list<MealFacts>}>
     */
    private function sections(array $meals, array $categories): array
    {
        if ($meals === []) {
            return [];
        }

        $sections = [];
        foreach ($categories as $id => $name) {
            $in = array_values(array_filter($meals, fn (MealFacts $m) => $m->categoryId === $id));
            if ($in !== []) {
                $sections[] = ['id' => $id, 'name' => $name, 'meals' => $in];
            }
        }

        $rest = array_values(array_filter($meals, fn (MealFacts $m) => ! isset($categories[$m->categoryId ?? 0])));
        if ($rest !== []) {
            $sections[] = ['id' => null, 'name' => $sections === [] ? null : 'أطباق أخرى', 'meals' => $rest];
        }

        return $sections;
    }

    /** @return list<RestaurantFacts> */
    private function build(): array
    {
        $mealCounts = array_count_values(array_map(fn (MealFacts $m) => $m->brandId, $this->meals->meals()));

        return Brand::query()
            ->restaurants()
            ->where('is_active', true)
            ->withCount(['products' => fn (Builder $q) => $q->where('is_active', true)])
            ->orderBy('name')
            ->get()
            ->map(fn (Brand $brand) => $this->facts($brand)->withMealCount($mealCounts[$brand->id] ?? 0))
            ->sortByDesc(fn (RestaurantFacts $r) => $r->mealCount)
            ->values()
            ->all();
    }

    private function facts(Brand $brand): RestaurantFacts
    {
        $phones = array_values(array_filter(array_map(function (?string $phone) {
            $number = AuthFormRequest::normalizeWhatsapp($phone);

            return $number ? ['label' => trim((string) $phone), 'href' => 'tel:'.$number] : null;
        }, [$brand->phone_1, $brand->phone_2])));
        $whatsapp = AuthFormRequest::normalizeWhatsapp($brand->whatsapp);

        return new RestaurantFacts(
            id: $brand->id,
            name: $brand->name,
            description: $brand->description,
            logo: $brand->logo ? Storage::disk('public')->url($brand->logo) : null,
            city: $brand->city?->label(),
            address: $brand->address,
            openingHours: $brand->opening_hours,
            phones: $phones,
            whatsappUrl: $whatsapp ? 'https://wa.me/'.ltrim($whatsapp, '+') : null,
            instagramUrl: $brand->instagram_url,
            facebookUrl: $brand->facebook_url,
            hasDelivery: $brand->has_delivery,
            deliveryNote: $brand->has_delivery ? $brand->delivery_note : null,
            productCount: (int) $brand->products_count,
            kind: $brand->kind,
            updatedOn: $brand->updated_at?->toDateString(),
            hours: OpeningHours::from($brand->open_days, $brand->opens_at, $brand->closes_at),
            slug: $brand->slug,
        );
    }
}
