<?php

namespace App\Filament\Clusters\Brands\Resources\Products\Schemas;

use App\Enums\Allergen;
use App\Models\Product;
use Filament\Forms\Components\CheckboxList;
use Filament\Support\Enums\GridDirection;

/**
 * What a dish holds that people are allergic to, chosen on the dish itself (the owner's decision) on
 * every page that writes one: its restaurant's, whoever approves it, and the platform's kitchen.
 * «ما فيه ولا واحد» is an answer of its own, so an empty list is never read as "holds none".
 * Kept on the product, not on its recipe: changing it never sends an approved dish back.
 */
final class AllergenField
{
    public const NONE = 'none';

    public static function make(): CheckboxList
    {
        $allergens = Allergen::cases();

        return CheckboxList::make('allergens')
            ->label('شو فيه من هدول؟')
            ->options([...array_combine(array_column($allergens, 'value'), array_map(fn (Allergen $a) => $a->label(), $allergens)), self::NONE => 'ما فيه ولا واحد'])
            ->descriptions(array_combine(array_column($allergens, 'value'), array_map(fn (Allergen $a) => $a->examples(), $allergens)))
            ->columns(['default' => 2, 'md' => 3, 'xl' => 5])
            ->gridDirection(GridDirection::Row)
            ->extraAttributes(['class' => 'ns-allergens'])
            ->live()
            // From the dish itself: a check list reads "nobody answered" as an empty list, which is
            // how "none of them" is kept.
            ->afterStateHydrated(fn (CheckboxList $component, ?Product $record) => $component->state(self::shown($record?->allergens)))
            ->afterStateUpdated(fn (CheckboxList $component, ?array $state, ?array $old) => $component->state(self::exclusive($state ?? [], $old ?? [])))
            ->dehydrateStateUsing(fn (?array $state) => self::answer($state))
            // Once answered it stays answered: people with an allergy rely on it.
            ->required(fn (?Product $record) => $record?->allergens !== null)
            ->markAsRequired(false)
            ->validationMessages(['required' => 'اختار اللي فيه، أو «ما فيه ولا واحد».']);
    }

    /**
     * What is typed, as it is kept: null while nobody answered, [] for none.
     *
     * @return list<string>|null
     */
    public static function answer(mixed $state): ?array
    {
        $chosen = array_values(array_intersect(array_column(Allergen::cases(), 'value'), (array) $state));

        return $chosen === [] && ! in_array(self::NONE, (array) $state, true) ? null : $chosen;
    }

    /**
     * @param  list<string>|null  $kept
     * @return list<string>
     */
    private static function shown(?array $kept): array
    {
        return $kept === [] ? [self::NONE] : ($kept ?? []);
    }

    /**
     * «ما فيه ولا واحد» clears the rest, and any of them clears it.
     *
     * @param  array<string>  $state
     * @param  array<string>  $old
     * @return list<string>
     */
    private static function exclusive(array $state, array $old): array
    {
        if (! in_array(self::NONE, $state, true)) {
            return array_values($state);
        }

        return in_array(self::NONE, $old, true) ? (array_values(array_diff($state, [self::NONE])) ?: [self::NONE]) : [self::NONE];
    }
}
