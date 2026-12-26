<?php

namespace App\Filament\Clusters\Brands\Resources\Products\Pages;

use App\Data\Nutrition\Made;
use App\Filament\Clusters\Brands\Resources\Preparations\PreparationResource;
use App\Filament\Clusters\Brands\Resources\Products\ProductResource;
use App\Filament\Support\Concerns\HiddenFromAdmin;
use App\Filament\Support\Concerns\SavesRecipe;
use App\Filament\Support\Concerns\ShowsRecipeNumbers;
use App\Filament\Support\Contracts\ShowsRecipe;
use App\Filament\Support\GuardedDelete;
use App\Support\SyrianPounds;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Icons\Heroicon;

/** A dish as its restaurant writes it, in the design of whoever approves it (RecipeSections). */
class EditProduct extends EditRecord implements ShowsRecipe
{
    use HiddenFromAdmin;
    use SavesRecipe {
        getFormActions as recipeActions;
    }
    use ShowsRecipeNumbers;

    protected static string $resource = ProductResource::class;

    /** "السلطات · 350 ل.س للعلبة" */
    #[Unexposed]
    public function getSubheading(): ?string
    {
        $dish = $this->product();
        $price = $dish->price ? SyrianPounds::text($dish->price).' لل'.$this->review()?->unit->getLabel() : null;

        return implode(' · ', array_filter([$dish->category()->value('name'), $price])) ?: null;
    }

    /** A preparation leads back to this dish. */
    #[Unexposed]
    public function madeUrl(string $key): string
    {
        return ($product = Made::id(Made::PRODUCT, $key)) !== null
            ? ProductResource::getUrl('edit', ['record' => $product])
            : PreparationResource::getUrl('edit', ['record' => Made::id(Made::PREPARATION, $key), 'return' => ProductResource::getUrl('edit', ['record' => $this->product()])]);
    }

    protected function getHeaderActions(): array
    {
        return [GuardedDelete::one(DeleteAction::make())->icon(Heroicon::OutlinedTrash)->outlined()];
    }

    /** @return array<Action> */
    protected function getFormActions(): array
    {
        return [...$this->recipeActions(), $this->totals()];
    }
}
