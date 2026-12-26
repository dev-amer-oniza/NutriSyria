<?php

namespace App\Filament\Clusters\Brands\Resources\Preparations\Pages\Concerns;

use App\Filament\Clusters\Brands\Resources\Preparations\PreparationResource;
use App\Filament\Clusters\Brands\Resources\Products\ProductResource;
use Livewire\Attributes\Locked;

/** A preparation's page opened from a product (?return=): the way back leads there, not to the list. */
trait ReturnsToProduct
{
    #[Locked]
    public ?string $returnTo = null;

    public function mountReturnsToProduct(): void
    {
        // Only a product page of this panel (its full address, host included): a crafted link
        // cannot send anyone elsewhere.
        $url = request()->query('return');
        $products = ProductResource::getUrl('index');
        $this->returnTo = is_string($url) && ($url === $products.'/create' || preg_match('#^'.preg_quote($products, '#').'/\d+/edit$#D', $url))
            ? $url : null;
    }

    /**
     * «رجوع للمنتج» when opened from a product, else back to the list (App\Filament\Support\BackLink).
     *
     * @return array{url: string, label: string}
     */
    public function backLink(): array
    {
        return $this->returnTo
            ? ['url' => $this->returnTo, 'label' => 'رجوع للمنتج']
            : ['url' => PreparationResource::getUrl('index'), 'label' => 'رجوع إلى '.PreparationResource::getNavigationLabel()];
    }
}
