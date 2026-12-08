<?php

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('keeps the user table behind the existing Super Admin user-management authorization', function (): void {
    $role = Role::query()->create(['name' => 'Super Admin', 'slug' => 'super_admin']);
    $role->permissions()->attach(Permission::query()->create([
        'name' => 'View Users',
        'slug' => 'users.view',
        'module' => 'users',
    ]));
    $admin = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $admin->roles()->attach($role);

    $this->actingAs($admin)->get('/settings/users')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/users/index')
            ->where('auth.canManageUsers', true)
            ->where('users.total', 1));

    $regularUser = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->actingAs($regularUser)->get('/settings/users')->assertForbidden();
});
