<?php

use App\Models\Department;
use App\Models\Permission;
use App\Models\Position;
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

    $this->viewPermission = Permission::create([
        'name' => 'View Users',
        'slug' => 'users.view',
        'module' => 'users',
    ]);

    $this->adminRole->permissions()->attach(
        $this->viewPermission->id
    );

    $this->admin->roles()->attach($this->adminRole->id);
});

it('allows super admin to view employee details', function () {
    $department = Department::create([
        'code' => 'SALES',
        'name' => 'Sales',
    ]);

    $position = Position::create([
        'department_id' => $department->id,
        'code' => 'SALES-STAFF',
        'name' => 'Sales Staff',
    ]);

    $role = Role::create([
        'name' => 'Sales Staff',
        'slug' => 'sales_staff',
    ]);

    $employee = User::factory()->create([
        'name' => 'Budi Santoso',
        'email' => 'budi@example.com',
        'position_id' => $position->id,
        'is_active' => true,
    ]);

    $employee->forceFill([
        'created_by' => $this->admin->id,
    ])->save();

    $employee->roles()->attach($role->id);

    $this->actingAs($this->admin)
        ->get(route('settings.users.show', $employee))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/users/show', false)
            ->where('employee.id', $employee->id)
            ->where('employee.name', 'Budi Santoso')
            ->where('employee.department', 'Sales')
            ->where('employee.position', 'Sales Staff')
            ->where('employee.roles.0.slug', 'sales_staff')
            ->where('employee.creator.id', $this->admin->id)
            ->missing('employee.password')
            ->missing('employee.two_factor_secret')
            ->etc()
        );
});

it('handles users without position or creator', function () {
    $this->admin->forceFill([
        'position_id' => null,
        'created_by' => null,
    ])->save();

    $this->actingAs($this->admin)
        ->get(route('settings.users.show', $this->admin))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/users/show', false)
            ->where('employee.department', null)
            ->where('employee.position', null)
            ->where('employee.creator', null)
            ->etc()
        );
});

it('denies regular users even with view permission', function () {
    $employee = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $role = Role::create([
        'name' => 'Sales Manager',
        'slug' => 'sales_manager',
    ]);

    $role->permissions()->attach($this->viewPermission->id);
    $employee->roles()->attach($role->id);

    $this->actingAs($employee)
        ->get(route('settings.users.show', $this->admin))
        ->assertForbidden();
});

it('returns 404 for a nonexistent user', function () {
    $this->actingAs($this->admin)
        ->get(route('settings.users.show', [
            'user' => 999999,
        ]))
        ->assertNotFound();
});
