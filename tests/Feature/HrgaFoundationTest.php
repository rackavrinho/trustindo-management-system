<?php

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function hrgaFoundationUser(bool $grantAccess = false): User
{
    $user = User::factory()->create([
        'email_verified_at' => now(),
        'is_active' => true,
    ]);

    if ($grantAccess) {
        $role = Role::query()->create([
            'name' => 'HRGA Foundation Access',
            'slug' => 'hrga_foundation_access',
        ]);
        $permission = Permission::query()->create([
            'name' => 'HRGA Foundation Access',
            'slug' => 'hr_ga.access',
            'module' => 'hr_ga',
        ]);
        $role->permissions()->attach($permission);
        $user->roles()->attach($role);
    }

    return $user;
}

it('denies HRGA foundation access unless a role explicitly grants it', function (): void {
    $user = hrgaFoundationUser();

    $this->actingAs($user)->get(route('hr-ga.index'))->assertForbidden();
});

it('renders only the informational foundation for an explicitly authorized user', function (): void {
    $user = hrgaFoundationUser(grantAccess: true);

    $this->actingAs($user)
        ->get(route('hr-ga.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('hrga/foundation')
            ->missing('employees')
            ->missing('medicalRecords')
        );
});

it('does not grant HRGA access from a Super Admin role name alone', function (): void {
    $user = hrgaFoundationUser();
    $role = Role::query()->create([
        'name' => 'Super Admin',
        'slug' => 'super_admin',
        'is_system' => true,
    ]);
    $user->roles()->attach($role);

    expect($user->fresh()->hasPermission('hr_ga.access'))->toBeFalse();
    $this->actingAs($user)->get(route('hr-ga.index'))->assertForbidden();
});

it('enables HRGA and QMS module restrictions independently', function (): void {
    expect(config('module_access.modules.hr_ga.available'))->toBeTrue()
        ->and(config('module_access.modules.qms.available'))->toBeTrue()
        ->and(config('module_access.permission_modules')['hr_ga.access'])->toBe('hr_ga')
        ->and(config('module_access.permission_modules')['qms.access'])->toBe('qms');
});
