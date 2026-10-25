<?php

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('recognizes user roles correctly', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $role = Role::create([
        'name' => 'Super Admin',
        'slug' => 'super_admin',
    ]);

    $user->roles()->attach($role->id);

    expect($user->hasRole('super_admin'))->toBeTrue()
        ->and($user->hasRole('sales_staff'))->toBeFalse();
});

it('recognizes permissions inherited from roles', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $role = Role::create([
        'name' => 'Super Admin',
        'slug' => 'super_admin',
    ]);

    $permission = Permission::create([
        'name' => 'Create Users',
        'slug' => 'users.create',
        'module' => 'users',
    ]);

    $user->roles()->attach($role->id);
    $role->permissions()->attach($permission->id);

    expect($user->hasPermission('users.create'))->toBeTrue()
        ->and($user->hasPermission('users.deactivate'))->toBeFalse();
});

it('denies permissions to users without roles', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    expect($user->hasRole('super_admin'))->toBeFalse()
        ->and($user->hasPermission('users.create'))->toBeFalse();
});

it('does not grant permissions assigned to another role', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $salesRole = Role::create([
        'name' => 'Sales Staff',
        'slug' => 'sales_staff',
    ]);

    $adminRole = Role::create([
        'name' => 'Super Admin',
        'slug' => 'super_admin',
    ]);

    $permission = Permission::create([
        'name' => 'Create Users',
        'slug' => 'users.create',
        'module' => 'users',
    ]);

    $user->roles()->attach($salesRole->id);
    $adminRole->permissions()->attach($permission->id);

    expect($user->hasRole('sales_staff'))->toBeTrue()
        ->and($user->hasPermission('users.create'))->toBeFalse();
});
