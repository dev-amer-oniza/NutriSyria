<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Auth\Access;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'latitude',
        'longitude',
        'email_verified_at',
        'is_active',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'google_id',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Only active accounts with a role get in: the built-in ones or one made from the panel.
     * Filament asks on every request, so deactivating a user or removing their role locks them
     * out immediately.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'admin'
            && $this->is_active !== false
            && $this->roles->isNotEmpty();
    }

    /**
     * Reads every restaurant's products and recipes: given "all products", or "approve the
     * official values", since approving means opening the recipes that wait (a role given only
     * the approval saw nothing to approve, the owner's report).
     */
    public function readsAllProducts(): bool
    {
        return $this->allows(Access::PRODUCTS_VIEW_ALL) || $this->allows(Access::NUTRITION_APPROVE);
    }

    /** The Syrian kitchen section: the admin, or anyone given its permission. */
    public function managesKitchen(): bool
    {
        return $this->allows(Access::KITCHEN_MANAGE);
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(Access::SUPER_ADMIN);
    }

    /** A permission check that never throws for an unknown permission; the super-admin has all. */
    public function allows(string $permission): bool
    {
        return $this->isSuperAdmin() || $this->checkPermissionTo($permission);
    }

    /**
     * The nutrition profile filled in on the site (null until the first step).
     *
     * @return HasOne<UserProfile, $this>
     */
    public function profile(): HasOne
    {
        return $this->hasOne(UserProfile::class);
    }

    /**
     * Templates chosen in place of the calculated one (App\Services\Nutrition\Criteria\PersonalCriteria).
     *
     * @return HasMany<UserDietTemplate, $this>
     */
    public function dietTemplates(): HasMany
    {
        return $this->hasMany(UserDietTemplate::class);
    }

    /**
     * A nutritionist's public profile on the site.
     *
     * @return HasOne<NutritionistProfile, $this>
     */
    public function nutritionistProfile(): HasOne
    {
        return $this->hasOne(NutritionistProfile::class);
    }

    /** The consultations this person asked for (App\Services\Consultations\ConsultationService). */
    public function consultationRequests(): HasMany
    {
        return $this->hasMany(ConsultationRequest::class);
    }

    public function brands(): BelongsToMany
    {
        return $this->belongsToMany(Brand::class, 'brand_user')->withTimestamps();
    }

    /** @var list<int>|null ids of the brands this user manages, loaded once per request */
    private ?array $managedBrandIds = null;

    /** @return list<int> */
    public function managedBrandIds(): array
    {
        return $this->managedBrandIds ??= DB::table('brand_user')
            ->where('user_id', $this->getKey())
            ->pluck('brand_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function managesBrand(?int $brandId): bool
    {
        return $brandId !== null && in_array($brandId, $this->managedBrandIds(), true);
    }

    /** @var list<int>|null ids of the brands whose recipes this nutritionist approves, loaded once per request */
    private ?array $reviewedBrandIds = null;

    /**
     * The clients whose recipes this person approves because the admin linked them (App\Services
     * \Brands\BrandNutritionist): only while the account is an active nutritionist.
     *
     * @return list<int>
     */
    public function reviewedBrandIds(): array
    {
        return $this->reviewedBrandIds ??= $this->is_active !== false && $this->hasRole(Access::NUTRITIONIST)
            ? DB::table('brands')->where('nutritionist_id', $this->getKey())->where('is_platform', false)->pluck('id')->map(fn ($id) => (int) $id)->all()
            : [];
    }

    public function reviewsBrand(?int $brandId): bool
    {
        return $brandId !== null && in_array($brandId, $this->reviewedBrandIds(), true);
    }

    /** Approves recipes: every restaurant's (the permission), or those of the clients linked to them. */
    public function approvesRecipes(): bool
    {
        return $this->allows(Access::NUTRITION_APPROVE) || $this->reviewedBrandIds() !== [];
    }
}
