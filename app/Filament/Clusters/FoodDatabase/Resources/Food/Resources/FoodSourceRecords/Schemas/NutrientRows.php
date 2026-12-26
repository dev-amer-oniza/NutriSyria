<?php

namespace App\Filament\Clusters\FoodDatabase\Resources\Food\Resources\FoodSourceRecords\Schemas;

use App\Enums\ConfidenceLevel;
use App\Enums\NutrientValueMethod;
use App\Enums\ValueQualifier;
use App\Filament\Support\NutrientColumns;
use App\Models\FoodNutrientValue;
use App\Models\Nutrient;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;

/**
 * What a source record says of a food, a short row for each nutrient we keep (the owner's decision:
 * a card for each made the page 8,500 px long). Every nutrient is listed, the ones its source does
 * not give left empty: an empty row is «not known», never zero, and is not kept in the database.
 * What a value came with (trace, how it was obtained, how sure) is behind its row's «⋯».
 */
final class NutrientRows
{
    private const DETAILS = ['value_qualifier', 'method', 'confidence_level'];

    public static function repeater(): Repeater
    {
        return Repeater::make('nutrientValues')
            // With its nutrient: each value saved copies its unit (FoodNutrientValue::saving).
            ->relationship(modifyQueryUsing: fn ($query) => $query->with('nutrient:id,unit'))
            ->hiddenLabel()
            ->table([TableColumn::make('المغذي'), TableColumn::make('القيمة لكل 100 غ')])
            ->schema([
                Text::make(fn (Get $get) => self::nameOf($get('nutrient_id')))->color('neutral'),
                TextInput::make('amount_per_100g')
                    ->label(fn (Get $get) => self::nameOf($get('nutrient_id')))
                    ->hiddenLabel()
                    ->extraInputAttributes(fn (Get $get) => ['aria-label' => self::nameOf($get('nutrient_id'))])
                    ->numeric()
                    ->inputMode('decimal')
                    ->minValue(0)
                    ->placeholder(fn (Get $get) => match (self::qualifier($get('value_qualifier'))) {
                        ValueQualifier::Trace => 'أثر',
                        ValueQualifier::BelowLod => 'تحت الكشف',
                        null => '—',
                    })
                    ->suffix(fn (Get $get) => self::unitOf($get('nutrient_id'))),
                Hidden::make('nutrient_id'),
                ...array_map(fn (string $detail) => Hidden::make($detail), self::DETAILS),
            ])
            ->extraItemActions([self::details()])
            ->extraAttributes(['class' => 'ns-nutrient-rows'])
            ->default(fn () => self::nutrients()->where('is_active', true)->map(self::emptyRow(...))->values()->all())
            ->loadStateFromRelationshipsUsing(static function (Repeater $component): void {
                $component->clearCachedExistingRecords();
                $component->fillFromRelationship();
                $component->rawState(self::everyNutrient($component->getRawState() ?? []));
            })
            ->mutateRelationshipDataBeforeCreateUsing(self::toCreate(...))
            ->mutateRelationshipDataBeforeSaveUsing(self::toSave(...))
            ->addable(false)
            ->deletable(false)
            ->reorderable(false);
    }

    /** What came with a value, written back to its row: it is saved with the page, like the number. */
    private static function details(): Action
    {
        $name = fn (array $arguments, Repeater $component): string => self::nameOf($component->getRawState()[$arguments['item'] ?? '']['nutrient_id'] ?? null);

        return Action::make('details')
            ->label(fn (array $arguments, Repeater $component) => 'تفاصيل '.$name($arguments, $component))
            ->icon(Heroicon::OutlinedEllipsisHorizontal)
            ->color('gray')
            ->modalWidth('md')
            ->modalDescription('بتنحفظ مع باقي الصفحة.')
            ->modalSubmitActionLabel('تم')
            ->fillForm(fn (array $arguments, Repeater $component) => array_intersect_key(
                $component->getRawState()[$arguments['item']] ?? [], array_flip(self::DETAILS)))
            ->schema([
                Select::make('value_qualifier')
                    ->label('ملاحظة القيمة')
                    ->options(ValueQualifier::class)
                    ->placeholder('لا شيء')
                    ->native(false),
                Select::make('method')
                    ->label('طريقة الحصول عليها')
                    ->options(NutrientValueMethod::class)
                    ->native(false),
                Select::make('confidence_level')
                    ->label('درجة الثقة')
                    ->options(ConfidenceLevel::class)
                    ->selectablePlaceholder(false)
                    ->required()
                    ->native(false),
            ])
            ->action(function (array $arguments, array $data, Repeater $component): void {
                $rows = $component->getRawState();
                if (! isset($rows[$arguments['item']])) {
                    return;
                }
                foreach (self::DETAILS as $detail) {
                    $value = $data[$detail] ?? null;
                    $rows[$arguments['item']][$detail] = $value instanceof BackedEnum ? $value->value : $value;
                }
                $component->rawState($rows);
            });
    }

    /**
     * The record's own rows in the nutrients' order, and an empty one for each we keep that it lacks.
     *
     * @param  array<string, array<string, mixed>>  $rows
     * @return array<string, array<string, mixed>>
     */
    private static function everyNutrient(array $rows): array
    {
        $kept = [];
        foreach ($rows as $key => $row) {
            $kept[(int) $row['nutrient_id']] = $key;
        }

        $all = [];
        foreach (self::nutrients() as $id => $nutrient) {
            if (isset($kept[$id])) {
                $all[$kept[$id]] = $rows[$kept[$id]];
            } elseif ($nutrient->is_active) {
                $all["nutrient-{$id}"] = self::emptyRow($nutrient);
            }
        }

        return $all;
    }

    /** @return array<string, mixed> */
    private static function emptyRow(Nutrient $nutrient): array
    {
        return [
            'nutrient_id' => $nutrient->id,
            'amount_per_100g' => null,
            'value_qualifier' => null,
            'method' => NutrientValueMethod::Imported->value,
            'confidence_level' => ConfidenceLevel::Reference->value,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null null: nothing was written in it, so nothing is kept
     */
    private static function toCreate(array $data): ?array
    {
        return self::isEmpty($data) || self::nutrient($data['nutrient_id'] ?? null) === null ? null : $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null null: nothing to write
     */
    private static function toSave(array $data, FoodNutrientValue $record): ?array
    {
        if (self::isEmpty($data)) {
            $record->delete();

            return null;
        }
        // The row is its nutrient's: only what is said of it changes.
        unset($data['nutrient_id']);
        // «trace» stood in place of a number: a number written now says more.
        if ($record->amount_per_100g === null && filled($data['amount_per_100g'])) {
            $data['value_qualifier'] = null;
        }

        return $record->fill($data)->isDirty() ? $data : null;
    }

    /** @param  array<string, mixed>  $data */
    private static function isEmpty(array $data): bool
    {
        return blank($data['amount_per_100g'] ?? null) && blank($data['value_qualifier'] ?? null);
    }

    private static function qualifier(mixed $value): ?ValueQualifier
    {
        return $value instanceof ValueQualifier ? $value : ValueQualifier::tryFrom((string) $value);
    }

    private static function nameOf(mixed $id): string
    {
        return (string) self::nutrient($id)?->name_ar;
    }

    /** Short enough for its place beside the number. */
    private static function unitOf(mixed $id): string
    {
        $unit = (string) self::nutrient($id)?->unit;

        return $unit === 'kJ' ? 'ك.ج' : NutrientColumns::unit($unit);
    }

    private static function nutrient(mixed $id): ?Nutrient
    {
        return self::nutrients()->get((int) $id);
    }

    /**
     * Read once per request: the page has a row for each of them.
     *
     * @return Collection<int, Nutrient>
     */
    private static function nutrients(): Collection
    {
        $memo = request()->attributes;
        if (! $memo->has('source_record_nutrients')) {
            $memo->set('source_record_nutrients', Nutrient::query()->orderBy('display_order')->orderBy('id')
                ->get(['id', 'name_ar', 'unit', 'is_active'])->keyBy('id'));
        }

        return $memo->get('source_record_nutrients');
    }
}
