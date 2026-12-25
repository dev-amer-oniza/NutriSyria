<?php

namespace App\Services\Brands;

use App\Auth\Access;
use App\Models\Brand;
use App\Models\User;
use App\Services\Nutrition\ProductNotices;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/**
 * The nutritionist a restaurant or brand works with (the owner's decision): optional, picked by
 * the admin on the client's page. They approve its recipes and hear when one waits; a client
 * without one stays with the reviewers.
 *
 * The right comes from the link itself (User::reviewedBrandIds, ProductPolicy), never from
 * «nutrition.approve», which opens every restaurant's recipes. It holds only while the account is
 * an active nutritionist: a stopped one keeps the link, and the reviewers take over meanwhile.
 */
class BrandNutritionist
{
    public function __construct(private readonly ProductNotices $notices) {}

    /** @return Builder<User> active accounts whose role is nutritionist */
    public function candidates(): Builder
    {
        return User::query()->where('is_active', true)->role(Access::NUTRITIONIST);
    }

    /**
     * For the picker, the one linked now included even if their account is stopped.
     *
     * @return array<int, string> user id => "name · email"
     */
    public function options(?Brand $brand = null): array
    {
        $options = [];
        foreach ($this->candidates()->orderBy('name')->get(['id', 'name', 'email']) as $user) {
            $options[(int) $user->id] = "{$user->name} · {$user->email}";
        }
        if ($brand?->nutritionist_id && ! isset($options[$brand->nutritionist_id])) {
            $linked = User::query()->find($brand->nutritionist_id, ['id', 'name']);
            if ($linked) {
                $options[(int) $linked->id] = "{$linked->name} (حسابه موقوف، بيعتمد المراجع)";
            }
        }

        return $options;
    }

    /** Who approves this client's recipes now, or null when that is the reviewers. */
    public function of(Brand $brand): ?User
    {
        if (! $brand->nutritionist_id || $brand->is_platform) {
            return null;
        }
        $brand->loadMissing('nutritionist.roles');
        $user = $brand->nutritionist;

        return $user instanceof User && $user->is_active !== false && $user->hasRole(Access::NUTRITIONIST) ? $user : null;
    }

    /**
     * The clients whose recipes a nutritionist approves now, whoever that is (of() for all of them,
     * in one query): the reviewers' own list is what is left.
     *
     * @return list<int>
     */
    public static function linkedBrandIds(): array
    {
        return Brand::query()->where('is_platform', false)
            ->whereHas('nutritionist', fn (Builder $user) => $user->where('is_active', true)
                ->whereHas('roles', fn (Builder $role) => $role->where('name', Access::NUTRITIONIST)))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** Their name as they show it on the site, else the account's. */
    public static function nameOf(User $nutritionist): string
    {
        return $nutritionist->loadMissing('nutritionistProfile')->nutritionistProfile?->display_name ?: $nutritionist->name;
    }

    /**
     * Link the client to a nutritionist, or to none. What is approved stays approved; what waits
     * goes to whoever is responsible now, in one notice.
     */
    public function assign(Brand $brand, ?int $userId): void
    {
        if ($userId === ($brand->nutritionist_id !== null ? (int) $brand->nutritionist_id : null)) {
            return;
        }
        $user = $userId === null ? null : $this->candidates()->find($userId);
        if ($brand->is_platform || ($userId !== null && ! $user instanceof User)) {
            throw new InvalidArgumentException('This account cannot approve a client\'s recipes.');
        }

        $brand->forceFill(['nutritionist_id' => $user?->id])->save();
        $brand->unsetRelation('nutritionist');
        $this->notices->handOver($brand, $user);
    }

    /**
     * Their account was saved from the users page: with the role gone the links go too, and an
     * account stopped or opened again hands over what waits.
     */
    public function accountSaved(User $user, bool $wasActive): void
    {
        $brands = Brand::query()->where('nutritionist_id', $user->id)->get();
        if ($brands->isEmpty()) {
            return;
        }
        if (! $user->hasRole(Access::NUTRITIONIST)) {
            $this->release($user);

            return;
        }
        if ($wasActive !== ($user->is_active !== false)) {
            $brands->each(fn (Brand $brand) => $this->notices->handOver($brand));
        }
    }

    /** They no longer approve for anyone (the account is deleted, or its role changed). */
    public function release(User $user): void
    {
        foreach (Brand::query()->where('nutritionist_id', $user->id)->get() as $brand) {
            $this->assign($brand, null);
        }
    }
}
