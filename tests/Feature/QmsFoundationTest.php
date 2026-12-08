<?php

use App\Models\Department;
use App\Models\Permission;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function qmsFoundationUser(array $permissions = [], bool $configured = false, array $modules = []): User
{
    $role = Role::query()->create([
        'name' => 'QMS Foundation Test Role',
        'slug' => 'qms_foundation_test_role',
    ]);

    $permissionIds = collect($permissions)->map(fn (string $slug) => Permission::query()->firstOrCreate(
        ['slug' => $slug],
        ['name' => $slug, 'module' => 'qms'],
    )->getKey());
    $role->permissions()->sync($permissionIds);

    $user = User::factory()->create([
        'email_verified_at' => now(),
        'is_active' => true,
        'module_access_configured' => $configured,
    ]);
    $user->roles()->attach($role->getKey());

    if ($configured) {
        $user->configureModuleAccess($modules);
    }

    return $user;
}

it('shares QMS navigation access only with users who have an explicit QMS permission', function (): void {
    $user = qmsFoundationUser();
    $this->actingAs($user)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('auth.canAccessQms', false));

    $adminRole = Role::query()->create([
        'name' => 'Super Admin',
        'slug' => 'super_admin',
        'is_system' => true,
    ]);
    $admin = User::factory()->create(['email_verified_at' => now(), 'is_active' => true]);
    $admin->roles()->attach($adminRole->getKey());

    $this->actingAs($admin)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('auth.canAccessQms', false));
});

it('does not grant QMS access based on a QMS department assignment', function (): void {
    $department = Department::query()->create(['code' => 'QMS', 'name' => 'QMS']);
    $position = Position::query()->create([
        'department_id' => $department->getKey(),
        'code' => 'QMS-STAFF',
        'name' => 'QMS Staff',
    ]);
    $user = qmsFoundationUser();
    $user->forceFill(['position_id' => $position->getKey()])->save();

    expect($user->fresh()->hasPermission('qms.access'))->toBeFalse();
    $this->actingAs($user)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('auth.canAccessQms', false));
});

it('does not infer QMS access from an HRGA permission', function (): void {
    $user = qmsFoundationUser(['hr_ga.access']);

    expect($user->hasPermission('qms.access'))->toBeFalse();
    $this->actingAs($user)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('auth.canAccessQms', false));
});

it('requires QMS module selection for configured users and does not grant HRGA access', function (): void {
    $user = qmsFoundationUser(['qms.access'], true, ['sales', 'dashboard']);
    expect($user->hasPermission('qms.access'))->toBeFalse();
    $user->configureModuleAccess(['qms', 'dashboard']);

    expect($user->hasPermission('qms.access'))->toBeTrue()
        ->and($user->hasPermission('hr_ga.access'))->toBeFalse()
        ->and($user->hasPermission('medical_records.view'))->toBeFalse();

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page->where('auth.canAccessQms', true));
});

it('does not expose a QMS content landing page; users enter through authorized sidebar links', function (): void {
    $user = qmsFoundationUser(['qms.access']);

    $this->actingAs($user)->get('/qms')->assertNotFound();
});

it('shares QMS access with navigation only for users who have the effective permission', function (): void {
    $user = qmsFoundationUser(['qms.access']);

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.canAccessQms', true)
            ->where('auth.canAccessHrga', false)
            ->where('auth.canViewMedicalRecords', false));

    $withoutQms = User::factory()->create(['email_verified_at' => now(), 'is_active' => true]);
    $this->actingAs($withoutQms)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('auth.canAccessQms', false));
});

it('defines qms.access without automatically granting it to Super Admin or other existing roles', function (): void {
    app(RbacSeeder::class)->run();

    $permission = Permission::query()->where('slug', 'qms.access')->firstOrFail();
    $superAdmin = Role::query()->where('slug', 'super_admin')->firstOrFail();

    expect($permission->module)->toBe('qms')
        ->and($superAdmin->permissions()->where('permissions.slug', 'qms.access')->exists())->toBeFalse();
});
