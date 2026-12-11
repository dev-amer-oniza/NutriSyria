<?php

namespace App\Filament\Clusters\Subscriptions\Resources\CalculatorSubscriptions\Tables;

use App\Enums\SubscriptionStatus;
use App\Models\CalculatorSubscription;
use App\Services\Calculator\CalculatorSubscriptions;
use App\Support\Site\SyrianDate;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

class CalculatorSubscriptionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->orderByRaw('case when status = ? then 0 else 1 end', [SubscriptionStatus::Pending->value])
                ->orderByDesc('id'))
            ->columns([
                TextColumn::make('user.name')
                    ->label('الشخص')
                    ->weight('bold')
                    ->description(fn (CalculatorSubscription $record) => $record->user->email)
                    ->searchable(['name', 'email']),
                TextColumn::make('created_at')
                    ->label('وصل')
                    ->formatStateUsing(fn (CalculatorSubscription $record) => $record->created_at?->locale('ar')->diffForHumans())
                    ->sortable(),
                TextColumn::make('status')
                    ->label('الحالة')
                    ->badge()
                    ->description(fn (CalculatorSubscription $record) => self::outcome($record)),
                TextColumn::make('starts_at')
                    ->label('بيبلّش')
                    ->formatStateUsing(fn (CalculatorSubscription $record) => self::day($record->starts_at))
                    ->description(fn (CalculatorSubscription $record) => self::time($record->starts_at))
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('ends_at')
                    ->label('بيخلص')
                    ->formatStateUsing(fn (CalculatorSubscription $record) => self::day($record->ends_at))
                    ->description(fn (CalculatorSubscription $record) => self::time($record->ends_at))
                    ->placeholder('—')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('الحالة')
                    ->options(SubscriptionStatus::class)
                    ->default(SubscriptionStatus::Pending->value),
            ])
            ->recordActions([
                self::receiptAction(),
                self::activateAction(),
                self::rejectAction(),
            ])
            ->emptyStateIcon(Heroicon::OutlinedReceiptPercent)
            ->emptyStateHeading('ما في إيصالات')
            ->emptyStateDescription(null);
    }

    /** Who answered it, and the reason of a rejection. */
    private static function outcome(CalculatorSubscription $record): ?string
    {
        $by = $record->reviewer?->name;

        return match ($record->status) {
            SubscriptionStatus::Active => $by ? 'فعّله '.$by : null,
            SubscriptionStatus::Rejected => $record->reject_reason.($by ? ' · '.$by : ''),
            SubscriptionStatus::Pending => null,
        };
    }

    /** "11 كانون الأول 2026 · 3:40 م", in Damascus time. */
    public static function when(?CarbonInterface $at): ?string
    {
        return $at ? self::day($at).' · '.self::time($at) : null;
    }

    private static function day(?CarbonInterface $at): ?string
    {
        return $at ? SyrianDate::date(self::local($at)) : null;
    }

    /** "3:40 م" */
    private static function time(?CarbonInterface $at): ?string
    {
        if ($at === null) {
            return null;
        }
        $local = self::local($at);

        return $local->format('g:i').' '.($local->hour < 12 ? 'ص' : 'م');
    }

    private static function local(CarbonInterface $at): CarbonInterface
    {
        return $at->copy()->setTimezone((string) config('site.daily.timezone'));
    }

    private static function receiptAction(): Action
    {
        return Action::make('receipt')
            ->label('الإيصال')
            ->icon(Heroicon::OutlinedEye)
            ->color('gray')
            ->authorize('viewReceipt')
            ->modalHeading(fn (CalculatorSubscription $record) => 'إيصال '.$record->user->name)
            ->modalContent(fn (CalculatorSubscription $record) => view('filament.clusters.subscriptions.components.receipt', ['subscription' => $record]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('إغلاق');
    }

    private static function activateAction(): Action
    {
        return Action::make('activate')
            ->label('فعّل')
            ->icon(Heroicon::OutlinedCheck)
            ->color('success')
            ->authorize('answer')
            ->modalHeading(fn (CalculatorSubscription $record) => 'تفعيل اشتراك '.$record->user->name)
            ->modalContent(fn (CalculatorSubscription $record) => view('filament.clusters.subscriptions.components.receipt', ['subscription' => $record]))
            ->modalSubmitActionLabel('فعّل الاشتراك')
            ->action(function (CalculatorSubscription $record) {
                try {
                    $ends = app(CalculatorSubscriptions::class)->activate($record, auth()->user());
                } catch (InvalidArgumentException) {
                    Notification::make()->title('هالإيصال انجاوب من قبل.')->warning()->send();

                    return;
                }
                Notification::make()->title('تفعّل الاشتراك لحد '.self::when($ends).'، ووصل الإشعار.')->success()->send();
            });
    }

    private static function rejectAction(): Action
    {
        return Action::make('reject')
            ->label('ارفض')
            ->icon(Heroicon::OutlinedXMark)
            ->color('danger')
            ->authorize('answer')
            ->modalHeading(fn (CalculatorSubscription $record) => 'رفض إيصال '.$record->user->name)
            ->modalSubmitActionLabel('ارفض وأرسل السبب')
            ->schema([
                Textarea::make('reason')
                    ->label('السبب')
                    ->placeholder('المبلغ ما وصل لحسابنا')
                    ->required()
                    ->rows(3)
                    ->maxLength(300),
            ])
            ->action(function (CalculatorSubscription $record, array $data) {
                try {
                    app(CalculatorSubscriptions::class)->reject($record, auth()->user(), (string) $data['reason']);
                } catch (InvalidArgumentException) {
                    Notification::make()->title('هالإيصال انجاوب من قبل.')->warning()->send();

                    return;
                }
                Notification::make()->title('انرفض الإيصال، ووصل السبب للشخص.')->success()->send();
            });
    }
}
