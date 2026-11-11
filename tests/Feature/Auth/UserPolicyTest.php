<?php

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;

uses(RefreshDatabase::class);

it('allows active super admin with permission to create users', function () {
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
    $assignPermission = Permission::create([
        'name' => 'Assign Roles',
        'slug' => 'roles.assign',
        'module' => 'roles',
    ]);

    $user->roles()->attach($role->id);
    $role->permissions()->attach([$permission->id, $assignPermission->id]);

    expect(Gate::forUser($user)->allows('create', User::class))
        ->toBeTrue();
});

it('requires explicit role assignment permission before creating user access assignments', function () {
    $user = User::factory()->create(['is_active' => true]);
    $role = Role::create(['name' => 'Super Admin', 'slug' => 'super_admin']);
    $permission = Permission::create([
        'name' => 'Create Users',
        'slug' => 'users.create',
        'module' => 'users',
    ]);

    $user->roles()->attach($role->id);
    $role->permissions()->attach($permission->id);

    expect(Gate::forUser($user)->denies('create', User::class))->toBeTrue();
});

it('denies regular users even with create permission', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $role = Role::create([
        'name' => 'Sales Manager',
        'slug' => 'sales_manager',
    ]);

    $permission = Permission::create([
        'name' => 'Create Users',
        'slug' => 'users.create',
        'module' => 'users',
    ]);

    $user->roles()->attach($role->id);
    $role->permissions()->attach($permission->id);

    expect(Gate::forUser($user)->denies('create', User::class))
        ->toBeTrue();
});

it('denies inactive super admin', function () {
    $user = User::factory()->create([
        'is_active' => false,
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

    expect(Gate::forUser($user)->denies('create', User::class))
        ->toBeTrue();
});

it('denies super admin without create permission', function () {
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $role = Role::create([
        'name' => 'Super Admin',
        'slug' => 'super_admin',
    ]);

    $user->roles()->attach($role->id);

    expect(Gate::forUser($user)->denies('create', User::class))
        ->toBeTrue();
});
