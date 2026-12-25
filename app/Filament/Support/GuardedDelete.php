<?php

namespace App\Filament\Support;

use App\Models\Contracts\RefusesDeletion;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * «حذف» for records others are made of (RefusesDeletion): a food in a recipe, a source with
 * records. Refused with the reason before anything is touched; the database would only fail.
 */
final class GuardedDelete
{
    public static function one(DeleteAction $action): DeleteAction
    {
        return $action->before(function (DeleteAction $action, Model $record): void {
            if ($record instanceof RefusesDeletion && $why = $record->deletionBlocker()) {
                Notification::make()->title('ما فيك تحذفه هلق')->body($why)->danger()->persistent()->send();
                $action->cancel();
            }
        });
    }

    /** One that must stay keeps them all: nothing is deleted, and each reason is told. */
    public static function many(DeleteBulkAction $action): DeleteBulkAction
    {
        return $action->before(function (DeleteBulkAction $action, Collection $records): void {
            $why = $records->map(fn (Model $record) => $record instanceof RefusesDeletion ? $record->deletionBlocker() : null)->filter();

            if ($why->isNotEmpty()) {
                $more = $why->count() - 5;
                Notification::make()->title('لم يُحذف شيء.')
                    ->body($why->take(5)->join(' ').($more > 0 ? " و{$more} غيرها." : ''))
                    ->danger()->persistent()->send();
                $action->cancel();
            }
        });
    }
}
