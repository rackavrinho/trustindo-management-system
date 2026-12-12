<?php

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    Cache::flush();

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
            ->where('active_tab', 'sessions')
            ->has('logs.data', 1)
            ->where('logs.data.0.action', 'user.deactivated')
            ->where('logs.data.0.actor.name', 'Admin Trustindo')
            ->where('logs.data.0.subject.label', $this->employee->name.' · #'.$this->employee->id)
            ->where('logs.data.0.old_values.is_active', true)
            ->where('logs.data.0.new_values.is_active', false)
            ->etc()
        );
});

it('keeps the selected audit tab in the page response for pagination links', function () {
    $this->actingAs($this->admin)
        ->get(route('settings.audit-logs.index', ['tab' => 'activity', 'page' => 2]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('active_tab', 'activity')
            ->etc()
        );
});

it('shows database sessions without exposing session identifiers or payloads', function () {
    config(['session.driver' => 'database', 'session.lifetime' => 120]);

    DB::table('sessions')->insert([
        'id' => 'private-session-id',
        'user_id' => $this->employee->id,
        'ip_address' => '192.0.2.12',
        'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0.0.0 Safari/537.36',
        'payload' => 'private-session-payload',
        'last_activity' => now()->timestamp,
    ]);

    $this->actingAs($this->admin)
        ->get(route('settings.audit-logs.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('session_available', true)
            ->where('sessions.total', 1)
            ->where('sessions.data.0.user', $this->employee->name)
            ->where('sessions.data.0.device', 'Chrome · Windows')
            ->where('sessions.data.0.ip_address', '192.0.2.12')
            ->where('sessions.data.0.status', 'Berlaku')
            ->missing('sessions.data.0.id')
            ->missing('sessions.data.0.payload')
            ->missing('sessions.data.0.user_agent')
            ->etc()
        );
});

it('includes department and module access changes in user activity details', function () {
    $log = AuditLog::create([
        'actor_id' => $this->admin->id,
        'subject_type' => $this->employee->getMorphClass(),
        'subject_id' => $this->employee->id,
        'action' => 'user.updated',
        'old_values' => ['department_access' => [1], 'module_access' => ['sales'], 'position_title' => 'Staff'],
        'new_values' => ['department_access' => [2], 'module_access' => ['sales', 'purchasing'], 'position_title' => 'Direksi'],
    ]);

    $this->actingAs($this->admin)
        ->get(route('settings.audit-logs.show', $log))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('log.old_values.department_access.0', 1)
            ->where('log.new_values.department_access.0', 2)
            ->where('log.new_values.module_access.1', 'purchasing')
            ->where('log.new_values.position_title', 'Direksi')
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

it('offers actions already recorded across department modules in the activity filter', function () {
    AuditLog::create([
        'actor_id' => $this->admin->id,
        'subject_type' => $this->employee->getMorphClass(),
        'subject_id' => $this->employee->id,
        'action' => 'problem_record.status_changed',
        'new_values' => ['status' => 'closed'],
    ]);

    $this->actingAs($this->admin)
        ->get(route('settings.audit-logs.index', ['tab' => 'activity']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('active_tab', 'activity')
            ->where('actions.0', 'problem_record.status_changed')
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
    $this->actingAs($employee)
        ->get(route('settings.audit-logs.index'))
        ->assertForbidden();

    $this->assertDatabaseCount('audit_logs', 1);
    $this->assertDatabaseHas('audit_logs', [
        'actor_id' => $employee->id,
        'action' => 'authorization.denied',
    ]);
});

it('keeps the authorization response when denied-attempt audit recording fails', function () {
    $audit = Mockery::mock(AuditLogService::class);
    $audit->shouldReceive('recordAuthorizationDenied')->once()->andThrow(new RuntimeException('audit unavailable'));
    $this->app->instance(AuditLogService::class, $audit);

    $this->actingAs($this->employee)
        ->get(route('settings.audit-logs.index'))
        ->assertForbidden();
});

it('denies super admin without audit view permission', function () {
    $this->adminRole->permissions()->detach($this->permission->id);

    $this->actingAs($this->admin)
        ->get(route('settings.audit-logs.index'))
        ->assertForbidden();
});
