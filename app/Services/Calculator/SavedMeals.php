<?php

namespace App\Services\Calculator;

use App\Data\Nutrition\CustomRecipeResult;
use App\Data\Nutrition\RecipeDraft;
use App\Data\Nutrition\RecipeLine;
use App\Exceptions\SavedMealRefused;
use App\Models\SavedMeal;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * "وجباتي": the calculator's meals a person keeps (stage 4, the owner's decisions 1a–5a). Saved
 * from an analysis the server has just made again, never from numbers the page sends. Free
 * accounts keep config('site.calculator.saved_free') meals, subscribers (and staff)
 * 'saved_max'. A photo lives on the private disk and only its owner opens it (3a).
 */
class SavedMeals
{
    private const DISK = 'local';

    public function __construct(private readonly CalculatorTrials $trials) {}

    /** How many this person may keep. */
    public function limit(User $user): int
    {
        return (int) config($this->trials->unlimited($user) ? 'site.calculator.saved_max' : 'site.calculator.saved_free');
    }

    /** @return Collection<int, SavedMeal> the person's meals, the last changed first (one query) */
    public function of(User $user): Collection
    {
        return SavedMeal::query()->where('user_id', $user->getKey())->latest('updated_at')->latest('id')->get();
    }

    /** One of the person's own meals; anyone else's is "not found". */
    public function find(User $user, int $id): SavedMeal
    {
        return SavedMeal::query()->where('user_id', $user->getKey())->findOrFail($id);
    }

    /**
     * Keeps the meal just analysed, as a new one or over $savedId (the meal it was opened from).
     *
     * @param  ?string  $photo  raw image bytes of a new photo (null: no new photo)
     * @param  bool  $keepPhoto  over an existing meal: keep its photo when no new one comes
     *
     * @throws SavedMealRefused when a new one would go past the person's limit
     */
    public function save(User $user, CustomRecipeResult $result, RecipeDraft $draft, ?int $from, ?int $savedId, ?string $photo, bool $keepPhoto): SavedMeal
    {
        return DB::transaction(function () use ($user, $result, $draft, $from, $savedId, $photo, $keepPhoto): SavedMeal {
            User::query()->whereKey($user->getKey())->lockForUpdate()->first();

            $meal = $savedId !== null ? $this->find($user, $savedId) : null;
            if ($meal === null) {
                $limit = $this->limit($user);
                if (SavedMeal::query()->where('user_id', $user->getKey())->count() >= $limit) {
                    throw new SavedMealRefused($this->trials->unlimited($user)
                        ? "وصلت لـ{$limit} وجبة محفوظة. احذف وجبة من وجباتي لتفرّغ مكان."
                        : "بالحساب المجاني فيك تحفظ {$limit} وجبات. اشترك لتحفظ لحد ".config('site.calculator.saved_max').' وجبة، أو احذف وحدة.', full: true);
                }
                $meal = new SavedMeal;
                $meal->forceFill(['user_id' => $user->getKey()]);
            }

            $old = $meal->photo_path;
            $path = $photo !== null ? $this->storePhoto($photo) : ($keepPhoto ? $old : null);
            $meal->forceFill([
                'name' => $result->meal->name,
                'recipe' => [
                    'from' => $from,
                    'lines' => array_map(fn (RecipeLine $l) => [
                        'record_id' => $l->recordId, 'unit_id' => $l->unitId, 'amount' => $l->amount,
                        'portion_id' => $l->portionId, 'after' => $l->addedAfterCooking,
                    ], $draft->lines),
                    'servings' => $draft->servings,
                    'weight_after' => $draft->weightAfterCookingG,
                ],
                'nutrients' => $result->meal->nutrients,
                'serving_grams' => $result->meal->servingGrams !== null ? round($result->meal->servingGrams, 1) : null,
                'photo_path' => $path,
            ]);
            $meal->updated_at = now(); // saved again unchanged still moves it to the top
            $meal->save();

            if ($old !== null && $old !== $path) {
                Storage::disk(self::DISK)->delete($old);
            }

            return $meal;
        });
    }

    public function delete(User $user, int $id): SavedMeal
    {
        $meal = $this->find($user, $id);
        $meal->delete();
        if ($meal->photo_path !== null) {
            Storage::disk(self::DISK)->delete($meal->photo_path);
        }

        return $meal;
    }

    public function disk(): string
    {
        return self::DISK;
    }

    /** The photo as the browser made it (WebP, JPEG or PNG), checked to be a picture; under a name of ours. */
    private function storePhoto(string $bytes): string
    {
        $info = @getimagesizefromstring($bytes);
        $ext = match ($info['mime'] ?? null) {
            'image/webp' => 'webp',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            default => throw new SavedMealRefused('ما قدرنا نقرأ الصورة. جرّب صورة تانية.'),
        };
        $path = 'saved-meals/'.Str::ulid()->toBase32().'.'.$ext;
        Storage::disk(self::DISK)->put($path, $bytes);

        return $path;
    }
}
