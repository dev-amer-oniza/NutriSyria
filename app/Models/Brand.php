<?php

namespace App\Models;

use App\Enums\BrandKind;
use App\Enums\SyrianGovernorate;
use App\Support\ArabicCount;
use App\Support\Site\RestaurantSlug;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property string $name
 * @property string|null $slug its English name in the page address (RestaurantSlug)
 * @property bool $is_platform
 * @property BrandKind $kind restaurant or brand; set by the admin only
 * @property int|null $nutritionist_id who approves its recipes; set by the admin only (BrandNutritionist)
 * @property list<int|string>|null $open_days Carbon dayOfWeek numbers (cast to array)
 * @property string|null $opens_at
 * @property string|null $closes_at
 */
class Brand extends Model
{
    protected $fillable = [
        'name', 'slug', 'kind', 'description', 'logo', 'phone_1', 'phone_2', 'has_delivery', 'is_active',
        'city', 'address', 'opening_hours', 'whatsapp', 'instagram_url', 'facebook_url', 'delivery_note',
        'open_days', 'opens_at', 'closes_at',
    ];

    /** @var array<string, mixed> */
    protected $attributes = ['kind' => 'restaurant'];

    protected function casts(): array
    {
        return [
            'has_delivery' => 'boolean',
            'is_active' => 'boolean',
            'is_platform' => 'boolean',
            'city' => SyrianGovernorate::class,
            'kind' => BrandKind::class,
            'open_days' => 'array',
        ];
    }

    /** A brand with a Latin name and no English address yet gets one from its name (RestaurantSlug). */
    protected static function booted(): void
    {
        static::saving(function (Brand $brand) {
            if (blank($brand->slug) && ! $brand->is_platform) {
                $brand->slug = RestaurantSlug::suggest((string) $brand->name, $brand->id);
            }
        });
    }

    /**
     * What its preparations and its meals are made of its own, then its meals, then the rest: a
     * recipe holds on to the preparations and products it uses, and a preparation to the products
     * in it, so the database refuses a client deleted in one go.
     */
    public function delete(): ?bool
    {
        return DB::transaction(function (): ?bool {
            PreparationIngredient::query()->whereIn('preparation_id', $this->preparations()->reorder()->select('id'))->delete();
            ProductRecipeIngredient::query()->whereIn('ingredient_product_id', $this->products()->select('id'))->delete();
            $this->products()->delete();

            return parent::delete();
        });
    }

    /** What goes with it, for whoever is about to delete it. */
    public function deletionWarning(): string
    {
        $meals = $this->products()->count();

        return "بينحذف «{$this->name}» وصفحته بالموقع".($meals > 0 ? '، ومعه '.ArabicCount::meals($meals).' بوصفاتها' : '')
            .'، وما في رجعة. إذا بدك توقفه بس، طفّي «نشط».';
    }

    /** The platform's own kitchen ("المطبخ السوري"), made by its migration. */
    public static function platform(): self
    {
        return static::query()->where('is_platform', true)->firstOrFail();
    }

    /** Real restaurants only: the platform's kitchen is not one of them. */
    public function scopeRestaurants(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_platform'), false);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /** The sections of this brand's menu, in the owner's order. */
    /** Its own preparations (كريمة تمر), used as ingredients in its products. */
    public function preparations(): HasMany
    {
        return $this->hasMany(Preparation::class)->orderBy('name');
    }

    public function categories(): HasMany
    {
        return $this->hasMany(ProductCategory::class)->menuOrder();
    }

    /** The users who manage this brand (brand owners). */
    public function managers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'brand_user')->withTimestamps();
    }

    /**
     * The nutritionist it works with, if any; whether they approve now is BrandNutritionist::of.
     *
     * @return BelongsTo<User, $this>
     */
    public function nutritionist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'nutritionist_id');
    }

    /** Brands the user manages; read straight from the pivot, so it works across connections. */
    public function scopeManagedBy(Builder $query, User $user): void
    {
        $query->whereIn($query->qualifyColumn('id'), $user->managedBrandIds());
    }
}
