<?php

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);
    $this->actingAs($user);
    $role = Role::query()->create(['name' => 'Dashboard role', 'slug' => 'dashboard-test-one']);
    $permission = Permission::query()->create(['name' => 'View department dashboard', 'slug' => 'dashboard.view_department', 'module' => 'dashboard']);
    $role->permissions()->attach($permission);
    $user->roles()->attach($role);
    $user->configureModuleAccess(['dashboard']);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

test('dashboard shares only the authenticated user fields required by the client', function () {
    $user = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);
    $role = Role::query()->create(['name' => 'Dashboard role', 'slug' => 'dashboard-test-two']);
    $permission = Permission::query()->firstOrCreate(['slug' => 'dashboard.view_department'], ['name' => 'View department dashboard', 'module' => 'dashboard']);
    $role->permissions()->attach($permission);
    $user->roles()->attach($role);
    $user->configureModuleAccess(['dashboard']);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.id', $user->id)
            ->where('auth.user.name', $user->name)
            ->where('auth.user.email', $user->email)
            ->where('auth.canViewCustomers', false)
            ->missing('auth.user.password')
            ->missing('auth.user.two_factor_secret')
            ->missing('auth.user.session_version')
            ->missing('auth.user.created_by')
            ->where('auth.user.is_active', true),
        );
});

test('dashboard is always available to active business roles without a dashboard allowlist entry', function () {
    foreach (['super_admin', 'admin', 'user'] as $slug) {
        $user = User::factory()->create(['is_active' => true]);
        $role = Role::query()->create(['name' => ucfirst($slug), 'slug' => $slug]);
        $user->roles()->attach($role->id);
        $user->forceFill(['module_access_configured' => true])->save();

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('auth.canViewDashboard', true));
    }
});

test('dashboard opens without business access while its business data remains empty', function () {
    $user = User::factory()->create(['is_active' => true]);
    $role = Role::query()->create(['name' => 'No business access', 'slug' => 'no_business_access']);
    $user->roles()->attach($role->id);
    $user->configureModuleAccess([]);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('items.total', 0)
            ->where('stats.active', 0)
            ->where('stats.waiting', 0)
            ->where('stats.attention', 0)
            ->where('stats.completed', 0)
            ->where('stats.completedToday', 0)
            ->where('departments', []));
});
