<?php

namespace App\Filament\Clusters\FoodDatabase\Resources\Food\Resources\FoodSourceRecords\Schemas;

use App\Enums\FoodSourceStatus;
use App\Models\FoodSourceRecord;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class FoodSourceRecordForm
{
    /**
     * One item of a source belongs to one record (food_source_item_unique): say which food
     * already holds it, rather than letting the database refuse the save.
     */
    private static function uniqueInSource(mixed $sourceId, ?FoodSourceRecord $record): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($sourceId, $record): void {
            if (blank($value) || blank($sourceId)) {
                return;
            }

            $taken = FoodSourceRecord::query()
                ->with('food:id,name_ar')
                ->where('data_source_id', $sourceId)
                ->where('external_ref', $value)
                ->when($record?->exists, fn ($q) => $q->whereKeyNot($record->getKey()))
                ->first();

            if ($taken) {
                $fail("هذا الرقم موجود في نفس المصدر لغذاء «{$taken->food?->name_ar}». افتح ذلك السجل بدل إضافته مرة ثانية.");
            }
        };
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('بيانات المصدر')
                    ->columns(2)
                    ->components([
                        Select::make('food_form_id')
                            ->label('الشكل')
                            ->relationship('foodForm', 'name_ar')
                            ->arabicSearch()
                            ->required()
                            ->preload()
                            ->searchable()
                            ->native(false),
                        Select::make('data_source_id')
                            ->label('المصدر')
                            ->relationship('dataSource', 'name')
                            ->required()
                            ->searchable()
                            ->native(false),
                        TextInput::make('external_ref')
                            ->label('الرقم المرجعي')
                            ->helperText('مثال: رقم العنصر في USDA')
                            ->maxLength(128)
                            ->rule(fn (Get $get, ?FoodSourceRecord $record) => self::uniqueInSource($get('data_source_id'), $record)),
                        Select::make('status')
                            ->label('الحالة')
                            ->options(FoodSourceStatus::class)
                            ->default(FoodSourceStatus::PendingReview)
                            ->required(),
                        Toggle::make('is_preferred')
                            ->label('مصدر مفضّل لهذا الغذاء'),
                        TextInput::make('refuse_pct')
                            ->label('نسبة الفاقد (غير الصالح للأكل)')
                            ->numeric()
                            ->suffix('%')
                            ->minValue(0)
                            ->maxValue(100),
                    ]),

                Section::make('القيم الغذائية')
                    ->description('لكل 100 غرام من هذا الشكل. الفاضي يعني غير معروف بهالمصدر، مو صفر.')
                    ->components([NutrientRows::repeater()]),

                Section::make('الصلاحية والملاحظات')
                    ->columns(2)
                    ->collapsed()
                    ->components([
                        DatePicker::make('valid_from')->label('صالح من'),
                        DatePicker::make('valid_to')->label('صالح حتى'),
                        Textarea::make('notes')
                            ->label('ملاحظات')
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
