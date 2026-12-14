<?php

namespace App\Data\Site;

use App\Enums\BrandKind;
use App\Support\Site\OpeningHours;

/** One active restaurant or brand as the public site shows it; empty details are null. */
final readonly class RestaurantFacts
{
    /** @param  list<array{label: string, href: string}>  $phones */
    public function __construct(
        public int $id,
        public string $name,
        public ?string $description,
        public ?string $logo,
        public ?string $city,
        public ?string $address,
        public ?string $openingHours,
        public array $phones,
        public ?string $whatsappUrl,
        public ?string $instagramUrl,
        public ?string $facebookUrl,
        public bool $hasDelivery,
        public ?string $deliveryNote,
        /** Active products, approved or not. */
        public int $productCount,
        /** Approved meals (with official values) shown on the site. */
        public int $mealCount = 0,
        public BrandKind $kind = BrandKind::Restaurant,
        /** When its details were last changed (Y-m-d), for "آخر تحديث". */
        public ?string $updatedOn = null,
        /** Opening days and times, when filled in the panel: they give "مفتوح الآن". */
        public ?OpeningHours $hours = null,
        /** Its English name in the page's address, when the admin gave one (RestaurantSlug). */
        public ?string $slug = null,
    ) {}

    /** Its page on the site: by its English name when it has one, else by its id. */
    public function url(): string
    {
        return route('site.brands.show', $this->slug ?? $this->id);
    }

    /** A Google Maps search for its address, or null without one. */
    public function mapUrl(): ?string
    {
        $place = array_filter([$this->address, $this->city]);

        return $place ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode(implode('، ', [...$place, 'سوريا'])) : null;
    }

    public function withMealCount(int $count): self
    {
        return new self(...[...get_object_vars($this), 'mealCount' => $count]);
    }

    public function hasContact(): bool
    {
        return $this->phones || $this->whatsappUrl || $this->instagramUrl || $this->facebookUrl;
    }
}
