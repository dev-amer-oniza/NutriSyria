<?php

namespace App\Services\Calculator;

use App\Auth\Access;
use App\Enums\FoodRequestStatus;
use App\Filament\Clusters\ImportReview\Resources\IngredientRequests\IngredientRequestResource;
use App\Models\IngredientRequest;
use App\Models\User;
use App\Notifications\SiteNotification;
use App\Services\Import\ArabicNormalizer;
use App\Services\Site\Kitchen\KitchenIngredientCatalog;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

/**
 * "ما لقيت المكوّن؟": an ingredient someone looked for in the meal calculator and could not find.
 * They send its name and what they know of it; the admin adds the food (USDA search or another
 * source) and links the request to its approved record. Requests for the same ingredient (same
 * name, Arabic spelling aside) are answered together, and everyone who asked hears in the site bell.
 */
class IngredientRequests
{
    public function __construct(private readonly KitchenIngredientCatalog $ingredients) {}

    public function request(User $user, string $name, ?string $details): IngredientRequest
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? $name);
        $details = filled($details) ? trim($details) : null;

        $request = new IngredientRequest;
        $request->forceFill([
            'user_id' => $user->getKey(),
            'name' => $name,
            'name_key' => ArabicNormalizer::normalize($name),
            'details' => $details,
            'status' => FoodRequestStatus::Pending,
        ])->save();

        $this->tellAdmins($request);

        return $request;
    }

    /** The admin added the ingredient: every request for it points to its record, and each person hears. */
    public function resolve(IngredientRequest $request, int $recordId, User $admin): int
    {
        $food = collect($this->ingredients->all())->firstWhere('id', $recordId)
            ?? throw new InvalidArgumentException('Not an ingredient the calculator offers: approve it first.');

        $same = $this->samePending($request);
        foreach ($same as $one) {
            $one->forceFill([
                'status' => FoodRequestStatus::Added,
                'food_source_record_id' => $recordId,
                'resolved_by' => $admin->getKey(),
                'resolved_at' => now(),
            ])->save();
            $one->user->notify(SiteNotification::ingredientAdded($one->name, $food['name']));
        }

        return $same->count();
    }

    /** It cannot be added: each person is told, with the admin's reason if given. */
    public function dismiss(IngredientRequest $request, User $admin, ?string $note = null): int
    {
        $note = filled($note) ? trim($note) : null;
        $same = $this->samePending($request);
        foreach ($same as $one) {
            $one->forceFill([
                'status' => FoodRequestStatus::Dismissed,
                'admin_note' => $note,
                'resolved_by' => $admin->getKey(),
                'resolved_at' => now(),
            ])->save();
            $one->user->notify(SiteNotification::ingredientDismissed($one->name, $note));
        }

        return $same->count();
    }

    /** @param  list<int>  $ids */
    public function delete(array $ids): int
    {
        return IngredientRequest::query()->whereKey($ids)->delete();
    }

    public function pendingCount(): int
    {
        return IngredientRequest::query()->where('status', FoodRequestStatus::Pending)->count();
    }

    /** @return Collection<int, IngredientRequest> */
    private function samePending(IngredientRequest $request)
    {
        if (! $request->isPending()) {
            throw new InvalidArgumentException('This request was answered already.');
        }

        return IngredientRequest::query()->with('user')
            ->where('status', FoodRequestStatus::Pending)
            ->where('name_key', $request->name_key)
            ->get();
    }

    /** Foods are added by the admins (USDA search and "من مصدر آخر" are theirs). */
    private function tellAdmins(IngredientRequest $request): void
    {
        $admins = User::query()->where('is_active', true)->role(Access::SUPER_ADMIN)->get();
        if ($admins->isEmpty()) {
            return;
        }

        Notification::make()
            ->title("مكوّن مطلوب: {$request->name}")
            ->body($request->details ? mb_strimwidth($request->details, 0, 140, '…') : 'من حاسبة الوجبات')
            ->icon('heroicon-o-inbox-arrow-down')
            ->info()
            ->actions([
                Action::make('open')
                    ->label('المكوّنات المطلوبة')
                    ->url(IngredientRequestResource::getUrl())
                    ->markAsRead(),
            ])
            ->sendToDatabase($admins);
    }
}
