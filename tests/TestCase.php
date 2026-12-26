<?php

namespace Tests;

use App\Auth\Access;
use App\Models\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Role and permission names are read once (Access): each test starts from its own database.
        Access::forget();
    }

    /** Signs in to the admin panel as a new active user with the given role (roles come from the migrations). */
    protected function signInAs(string $role = Access::SUPER_ADMIN, array $attributes = []): User
    {
        $user = User::forceCreate($attributes + [
            'name' => $role, 'email' => $role.'-'.uniqid().'@example.test', 'password' => 'secret-password', 'is_active' => true,
        ]);
        $user->assignRole($role);

        $this->actingAs($user);
        Filament::setCurrentPanel('admin');

        return $user;
    }

    /** A role made from the panel that sees every restaurant's products, and neither manages nor approves them. */
    protected function readerOfAllProducts(): string
    {
        Role::firstOrCreate(['name' => 'custom-reader', 'guard_name' => 'web'], ['label' => 'قارئ المنتجات'])
            ->givePermissionTo(Access::PRODUCTS_VIEW_ALL);

        return 'custom-reader';
    }
}
