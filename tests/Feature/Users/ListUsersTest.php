
<?php

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();

    $this->admin = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->adminRole = Role::create([
        'name' => 'Super Admin',
        'slug' => 'super_admin',
    ]);

    $permission = Permission::create([
        'name' => 'View Users',
        'slug' => 'users.view',
        'module' => 'users',
    ]);

    $this->adminRole->permissions()->attach($permission->id);
    $this->admin->roles()->attach($this->adminRole->id);
});

it('allows super admin to view users', function () {
    $this->actingAs($this->admin)
        ->get(route('settings.users.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/users/index', false)
            ->has('users.data', 1)
            ->where('users.data.0.email', $this->admin->email)
            ->missing('users.data.0.password')
            ->etc()
        );
});

it('allows searching employees by name', function () {
    User::factory()->create([
        'name' => 'Budi Santoso',
        'email' => 'budi@example.com',
    ]);

    User::factory()->create([
        'name' => 'Citra Permata',
        'email' => 'citra@example.com',
    ]);

    $this->actingAs($this->admin)
        ->get(route('settings.users.index', [
            'search' => 'CITRA',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/users/index', false)
            ->where('users.total', 1)
            ->where('users.data.0.name', 'Citra Permata')
            ->where('filters.search', 'CITRA')
            ->etc()
        );
});

it('prevents regular users from viewing user management', function () {
    $employee = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($employee)
        ->get(route('settings.users.index'))
        ->assertForbidden();
});

it('prevents inactive super admins from viewing users', function () {
    $this->admin->forceFill([
        'is_active' => false,
    ])->save();

    $response = $this->actingAs($this->admin)
        ->get(route('settings.users.index'));

    expect(in_array($response->status(), [302, 403], true))
        ->toBeTrue();

    $this->assertGuest();
});
