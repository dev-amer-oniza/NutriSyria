<?php

namespace App\Filament\Support;

use App\Data\Nutrition\Made;
use App\Data\Nutrition\PreviewedRecipe;
use App\Filament\Clusters\Brands\Resources\Products\Schemas\AllergenField;
use App\Filament\Clusters\Brands\Resources\Products\Schemas\IngredientRows;
use App\Filament\Clusters\Brands\Resources\Products\Schemas\ProductForm;
use App\Filament\Support\Contracts\ShowsRecipe;
use App\Livewire\ReviewNotesPanel;
use App\Models\Product;
use App\Services\Nutrition\RecipeDiff;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;

/**
 * What a recipe's page is made of, the same for whoever approves it and for its restaurant (the
 * owner's design): «كل مكوّن شو فيه؟» across the page, and under it a bar of tabs with one part open
 * at a time. A part that still lacks something is marked on the bar, whichever is open.
 */
final class RecipeSections
{
    private const ROWS = 'recipe-rows';

    private const COOKING = 'recipe-cooking';

    private const MADE = 'recipe-preparations';

    private const ALLERGENS = 'recipe-allergens';

    private const NOTES = 'recipe-notes';

    private const INCOMPLETE = 'ناقصة';

    public static function breakdown(): Section
    {
        return Section::make('كل مكوّن شو فيه؟')
            ->description(fn (ShowsRecipe $livewire) => self::sold($livewire->preview()))
            ->components([
                View::make('filament.recipe.breakdown')
                    ->viewData(fn (ShowsRecipe $livewire) => ['preview' => $livewire->preview(), 'was' => $livewire->review()?->wasKcal]),
            ])
            ->extraAttributes(['class' => 'ns-breakdown']);
    }

    /**
     * @param  list<Tab>  $before  the page's own parts, first on the bar, and open on a new dish
     */
    public static function tabs(array $before = []): Tabs
    {
        $tabs = [
            ...$before,
            self::tab(self::ROWS, 'الوصفة', fn (ShowsRecipe $livewire) => match (true) {
                ! $livewire->recipeBegun() => null,
                $livewire->preview()->lacksRows() => self::INCOMPLETE,
                default => (string) count($livewire->preview()->draft->lines),
            })
                ->schema([
                    Group::make([IngredientRows::repeater()])->relationship('recipe'),
                    Actions::make([ProductForm::newPreparation()]),
                ]),
            self::tab(self::COOKING, 'الطبخة', fn (ShowsRecipe $livewire) => $livewire->recipeBegun() && $livewire->preview()->lacksWeight() ? self::INCOMPLETE : null)
                ->schema([Group::make(ProductForm::cookingFields())->relationship('recipe')->columns(2)]),
            self::tab(self::MADE, fn (ShowsRecipe $livewire) => self::madeLabel($livewire->made()), fn (ShowsRecipe $livewire) => (string) count($livewire->made()))
                ->visible(fn (ShowsRecipe $livewire) => $livewire->made() !== [])
                ->schema([
                    View::make('filament.recipe.made')
                        ->viewData(fn (ShowsRecipe $livewire) => ['made' => $livewire->made(), 'url' => $livewire->madeUrl(...)]),
                ]),
            self::tab(self::ALLERGENS, 'مسبّبات الحساسية', fn (ShowsRecipe $livewire) => $livewire->recipeBegun() && $livewire->preview()->lacksAllergens ? self::INCOMPLETE : null)
                ->schema([
                    AllergenField::make(),
                    View::make('filament.recipe.allergen-foods')
                        ->viewData(fn (ShowsRecipe $livewire) => ['foods' => $livewire->preview()->foods(), 'inside' => $livewire->allergensInside()]),
                ]),
            self::tab(self::NOTES, 'ملاحظات المراجعة', fn (ShowsRecipe $livewire) => ($open = $livewire->openNotes()) > 0 ? (string) $open : null)
                ->visible(fn (?Product $record) => $record !== null)
                ->schema([Livewire::make(ReviewNotesPanel::class, fn (Product $record) => ['productId' => $record->id])]),
        ];

        return Tabs::make('أقسام الوصفة')
            ->tabs($tabs)
            // Opened on the recipe, on the note that waits for an answer, or where a new dish begins.
            ->activeTab(fn (ShowsRecipe $livewire, Tabs $component, ?Product $record) => $record === null ? 1 : 1 + (int) array_search(
                $livewire->openNotes() > 0 ? self::NOTES : self::ROWS,
                array_map(fn ($tab) => $tab instanceof Tab ? $tab->getId() : null, array_values($component->getChildSchema()->getComponents())), true))
            ->extraAttributes(['class' => 'ns-recipe-tabs']);
    }

    /** The part of the page to complete or correct first, by its id; null when nothing is wrong. */
    public static function toComplete(PreviewedRecipe $preview): ?string
    {
        return match (true) {
            $preview->lacksRows() => self::ROWS,
            $preview->lacksWeight() => self::COOKING,
            $preview->wrongMade !== null => self::MADE,
            $preview->impossible !== null => self::COOKING,
            $preview->lacksAllergens => self::ALLERGENS,
            default => null,
        };
    }

    /**
     * What the tab of the restaurant's own is called, after what is in it.
     *
     * @param  array<string, mixed>  $made  ShowsRecipe::made
     */
    public static function madeLabel(array $made): string
    {
        $products = count(array_filter(array_keys($made), fn (string $key) => Made::id(Made::PRODUCT, $key) !== null));

        return match ($products) {
            0 => 'التحضيرات',
            count($made) => 'منتجات جوّاه',
            default => 'تحضيرات ومنتجات',
        };
    }

    /**
     * @param  string|\Closure(ShowsRecipe): string  $label
     * @param  \Closure  $badge  how many there are, or that something is missing
     */
    private static function tab(string $id, string|\Closure $label, \Closure $badge): Tab
    {
        return Tab::make($label)->id($id)->badge($badge)
            ->badgeColor(fn (?string $badge) => match (true) {
                $badge === self::INCOMPLETE => 'danger',
                $id === self::NOTES => 'warning',
                default => 'gray',
            });
    }

    /** "لعلبة واحدة (237 غ)" */
    private static function sold(PreviewedRecipe $preview): string
    {
        return "ل{$preview->unit->one()}".($preview->grams() !== null ? ' ('.RecipeDiff::number($preview->grams()).' غ)' : '');
    }
}
