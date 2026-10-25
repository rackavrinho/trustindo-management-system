<?php

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();

    $this->admin = User::factory()->create([
        'name' => 'Admin Trustindo',
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->adminRole = Role::create([
        'name' => 'Super Admin',
        'slug' => 'super_admin',
    ]);

    $this->permission = Permission::create([
        'name' => 'View Audit Logs',
        'slug' => 'audit_logs.view',
        'module' => 'audit_logs',
    ]);

    $this->adminRole->permissions()->attach($this->permission->id);
    $this->admin->roles()->attach($this->adminRole->id);

    $this->employee = User::factory()->create([
        'is_active' => true,
    ]);
});

it('allows super admin to view audit log history', function () {
    AuditLog::create([
        'actor_id' => $this->admin->id,
        'subject_type' => $this->employee->getMorphClass(),
        'subject_id' => $this->employee->id,
        'action' => 'user.deactivated',
        'old_values' => ['is_active' => true],
        'new_values' => ['is_active' => false],
    ]);

    $this->actingAs($this->admin)
        ->get(route('settings.audit-logs.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/audit-logs/index', false)
            ->has('logs.data', 1)
            ->where('logs.data.0.action', 'user.deactivated')
            ->where('logs.data.0.actor.name', 'Admin Trustindo')
            ->where('logs.data.0.old_values.is_active', true)
            ->where('logs.data.0.new_values.is_active', false)
            ->etc()
        );
});

it('filters audit logs by action', function () {
    foreach (['user.created', 'user.updated', 'user.deactivated'] as $action) {
        AuditLog::create([
            'actor_id' => $this->admin->id,
            'subject_type' => $this->employee->getMorphClass(),
            'subject_id' => $this->employee->id,
            'action' => $action,
        ]);
    }

    $this->actingAs($this->admin)
        ->get(route('settings.audit-logs.index', [
            'action' => 'user.updated',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/audit-logs/index', false)
            ->where('logs.total', 1)
            ->where('logs.data.0.action', 'user.updated')
            ->etc()
        );
});

it('searches audit logs by actor name', function () {
    $otherActor = User::factory()->create([
        'name' => 'Budi Santoso',
    ]);

    foreach ([$this->admin, $otherActor] as $actor) {
        AuditLog::create([
            'actor_id' => $actor->id,
            'subject_type' => $this->employee->getMorphClass(),
            'subject_id' => $this->employee->id,
            'action' => 'user.updated',
        ]);
    }

    $this->actingAs($this->admin)
        ->get(route('settings.audit-logs.index', [
            'search' => 'BUDI',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/audit-logs/index', false)
            ->where('logs.total', 1)
            ->where('logs.data.0.actor.name', 'Budi Santoso')
            ->etc()
        );
});

it('denies regular users even with audit view permission', function () {
    $role = Role::create([
        'name' => 'Sales Staff',
        'slug' => 'sales_staff',
    ]);

    $role->permissions()->attach($this->permission->id);

    $employee = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $employee->roles()->attach($role->id);

    $this->actingAs($employee)
        ->get(route('settings.audit-logs.index'))
        ->assertForbidden();
});

it('denies super admin without audit view permission', function () {
    $this->adminRole->permissions()->detach($this->permission->id);

    $this->actingAs($this->admin)
        ->get(route('settings.audit-logs.index'))
        ->assertForbidden();
});
