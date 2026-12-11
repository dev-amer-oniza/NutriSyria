<?php

namespace App\Filament\Clusters\ImportReview\Resources\IngredientRequests\Tables;

use App\Enums\FoodRequestStatus;
use App\Models\IngredientRequest;
use App\Services\Calculator\IngredientRequests;
use App\Services\Site\Kitchen\KitchenIngredientCatalog;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

class IngredientRequestsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            // How many asked for the same dish (one subquery, not a query per row), most asked first.
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->select('ingredient_requests.*')
                ->selectSub(IngredientRequest::query()->from('ingredient_requests as same')
                    ->selectRaw('count(*)')
                    ->whereColumn('same.name_key', 'ingredient_requests.name_key')
                    ->where('same.status', FoodRequestStatus::Pending->value), 'asked_count')
                ->orderByRaw('case when status = ? then 0 else 1 end', [FoodRequestStatus::Pending->value])
                ->orderByDesc('asked_count')
                ->orderByDesc('id'))
            ->columns([
                TextColumn::make('name')
                    ->label('المكوّن')
                    ->weight('bold')
                    ->searchable()
                    ->description(fn (IngredientRequest $record) => $record->details)
                    ->wrap(),
                TextColumn::make('asked_count')
                    ->label('طلبها')
                    ->badge()
                    ->color('warning')
                    ->formatStateUsing(fn ($state, IngredientRequest $record) => $record->isPending() ? ((int) $state === 1 ? 'شخص واحد' : $state.' أشخاص') : null)
                    ->placeholder('—'),
                TextColumn::make('user.name')
                    ->label('من')
                    ->description(fn (IngredientRequest $record) => $record->created_at?->locale('ar')->diffForHumans()),
                TextColumn::make('status')
                    ->label('الحالة')
                    ->badge()
                    ->description(fn (IngredientRequest $record) => $record->record?->food->name_ar ?? $record->admin_note),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('الحالة')
                    ->options(FoodRequestStatus::class)
                    ->default(FoodRequestStatus::Pending->value),
            ])
            ->recordActions([
                self::addedAction(),
                self::dismissAction(),
                self::deleteAction(),
            ])
            ->toolbarActions([
                BulkAction::make('delete')
                    ->label('حذف المحدد')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->authorize('deleteAny')
                    ->requiresConfirmation()
                    ->modalHeading('حذف الطلبات المحددة')
                    ->modalDescription(self::DELETE_NOTE)
                    ->modalSubmitActionLabel('احذف')
                    ->deselectRecordsAfterCompletion()
                    ->action(function (Collection $records) {
                        $count = app(IngredientRequests::class)->delete(array_values(array_map('intval', $records->modelKeys())));
                        Notification::make()->title("حُذف {$count} من الطلبات.")->success()->send();
                    }),
            ])
            ->emptyStateIcon(Heroicon::OutlinedInboxArrowDown)
            ->emptyStateHeading('لا مكوّنات مطلوبة')
            ->emptyStateDescription('حين يطلب أحد مكوّناً ما لقيه بحاسبة الوجبات، يظهر هنا مع تفاصيله.');
    }

    private static function addedAction(): Action
    {
        return Action::make('added')
            ->label('أُضيف')
            ->icon(Heroicon::OutlinedCheck)
            ->color('success')
            ->authorize('answer')
            ->modalHeading(fn (IngredientRequest $record) => "ربط «{$record->name}» بغذاء")
            ->modalDescription('أضف الغذاء أولاً من «إضافة أغذية»، ثم اختره هنا. يصل إشعار لكل من طلبه، ويظهر له بالحاسبة.')
            ->modalSubmitActionLabel('اربط وأرسل الإشعار')
            ->schema([
                Select::make('record_id')
                    ->label('الغذاء')
                    ->helperText('الأغذية المعتمدة التي تظهر بالحاسبة فقط.')
                    ->options(fn () => collect(app(KitchenIngredientCatalog::class)->all())
                        ->mapWithKeys(fn (array $i) => [$i['id'] => $i['name'].($i['form'] ? " · {$i['form']}" : '')." · {$i['source']}"])->all())
                    ->searchable()
                    ->required(),
            ])
            ->action(fn (IngredientRequest $record, array $data) => self::run(
                fn () => app(IngredientRequests::class)->resolve($record, (int) $data['record_id'], auth()->user()),
                'رُبطت الطلبات بالغذاء، ووصل الإشعار لكل من طلبه.',
            ));
    }

    private static function dismissAction(): Action
    {
        return Action::make('dismiss')
            ->label('لن يُضاف')
            ->icon(Heroicon::OutlinedXMark)
            ->color('gray')
            ->authorize('answer')
            ->modalHeading(fn (IngredientRequest $record) => "«{$record->name}» لن يُضاف")
            ->modalSubmitActionLabel('أرسل')
            ->schema([
                Textarea::make('note')
                    ->label('السبب (اختياري)')
                    ->helperText('يصل لمن طلبه بالإشعار. مثلاً: "غير متوفر بمصادرنا بعد".')
                    ->rows(3)
                    ->maxLength(300),
            ])
            ->action(fn (IngredientRequest $record, array $data) => self::run(
                fn () => app(IngredientRequests::class)->dismiss($record, auth()->user(), $data['note'] ?? null),
                'أُرسل الرد لكل من طلبه.',
            ));
    }

    private const DELETE_NOTE = 'يختفي من القائمة فقط، بلا إشعار لأحد.';

    private static function deleteAction(): Action
    {
        return Action::make('delete')
            ->label('حذف')
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->authorize('delete')
            ->requiresConfirmation()
            ->modalHeading(fn (IngredientRequest $record) => "حذف طلب «{$record->name}»")
            ->modalDescription(self::DELETE_NOTE)
            ->modalSubmitActionLabel('احذف')
            ->action(function (IngredientRequest $record) {
                app(IngredientRequests::class)->delete([(int) $record->getKey()]);
                Notification::make()->title('حُذف الطلب.')->success()->send();
            });
    }

    private static function run(callable $step, string $done): void
    {
        try {
            $step();
        } catch (InvalidArgumentException) {
            Notification::make()->title('هذا الغذاء غير معتمد بعد، أو الطلب أُجيب من قبل.')->warning()->send();

            return;
        }

        Notification::make()->title($done)->success()->send();
    }
}
