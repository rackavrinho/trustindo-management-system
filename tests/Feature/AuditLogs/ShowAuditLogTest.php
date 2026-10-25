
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
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->adminRole = Role::create([
        'name' => 'Super Admin',
        'slug' => 'super_admin',
    ]);

    $this->adminRole->forceFill([
        'is_system' => true,
    ])->save();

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

    $this->log = AuditLog::create([
        'actor_id' => $this->admin->id,
        'subject_type' => $this->employee->getMorphClass(),
        'subject_id' => $this->employee->id,
        'action' => 'user.updated',
        'old_values' => [
            'name' => 'Old Name',
            'password' => 'must-not-be-exposed',
        ],
        'new_values' => [
            'name' => 'New Name',
            'password' => 'must-not-be-exposed',
        ],
        'ip_address' => '192.0.2.10',
        'user_agent' => 'Pest Test',
    ]);
});

it('allows super admin to view audit log details', function () {
    $this->actingAs($this->admin)
        ->get(route('settings.audit-logs.show', $this->log))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/audit-logs/show', false)
            ->where('log.id', $this->log->id)
            ->where('log.action', 'user.updated')
            ->where('log.actor.id', $this->admin->id)
            ->where('log.subject.id', $this->employee->id)
            ->where('log.old_values.name', 'Old Name')
            ->where('log.new_values.name', 'New Name')
            ->where('log.ip_address', '192.0.2.10')
            ->missing('log.old_values.password')
            ->missing('log.new_values.password')
            ->etc()
        );
});

it('handles audit logs without an actor', function () {
    $systemLog = $this->log->replicate();

    $systemLog->actor_id = null;
    $systemLog->save();

    $this->actingAs($this->admin)
        ->get(route('settings.audit-logs.show', $systemLog))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/audit-logs/show', false)
            ->where('log.id', $systemLog->id)
            ->where('log.actor', null)
            ->etc()
        );
});

it('denies regular users even with audit view permission', function () {
    $role = Role::create([
        'name' => 'Sales Manager',
        'slug' => 'sales_manager',
    ]);

    $role->permissions()->attach($this->permission->id);

    $actor = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $actor->roles()->attach($role->id);

    $this->actingAs($actor)
        ->get(route('settings.audit-logs.show', $this->log))
        ->assertForbidden();
});

it('denies super admin without audit view permission', function () {
    $this->adminRole->permissions()->detach($this->permission->id);

    $this->actingAs($this->admin)
        ->get(route('settings.audit-logs.show', $this->log))
        ->assertForbidden();
});

it('returns 404 for nonexistent audit logs', function () {
    $this->actingAs($this->admin)
        ->get(route('settings.audit-logs.show', [
            'auditLog' => 999999,
        ]))
        ->assertNotFound();
});

it('requires authentication to view audit log details', function () {
    $this->get(route('settings.audit-logs.show', $this->log))
        ->assertRedirect(route('login'));
});
