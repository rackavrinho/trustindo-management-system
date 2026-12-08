
<?php

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();

    $this->adminRole = Role::create([
        'name' => 'Super Admin',
        'slug' => 'super_admin',
    ]);

    $this->adminRole->forceFill([
        'is_system' => true,
    ])->save();

    $this->reactivatePermission = Permission::create([
        'name' => 'Reactivate Users',
        'slug' => 'users.reactivate',
        'module' => 'users',
    ]);

    $this->adminRole->permissions()->attach(
        $this->reactivatePermission->id
    );

    $this->admin = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->admin->roles()->attach($this->adminRole->id);

    $this->staffRole = Role::create([
        'name' => 'Sales Staff',
        'slug' => 'sales_staff',
    ]);

    $this->employee = User::factory()->create([
        'is_active' => false,
        'email_verified_at' => null,
    ]);

    $this->employee->roles()->attach($this->staffRole->id);
});

it('allows super admin to reactivate an employee', function () {
    $this->actingAs($this->admin)
        ->patch(route('settings.users.reactivate', $this->employee))
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status');

    $employee = $this->employee->fresh();

    expect($employee->is_active)->toBeTrue()
        ->and($employee->hasRole('sales_staff'))->toBeTrue()
        ->and($employee->hasVerifiedEmail())->toBeFalse();
});

it('handles an already active employee', function () {
    $this->employee->forceFill([
        'is_active' => true,
    ])->save();

    $this->actingAs($this->admin)
        ->patch(route('settings.users.reactivate', $this->employee))
        ->assertRedirect()
        ->assertSessionHas(
            'status',
            'Akun karyawan sudah dalam keadaan aktif.'
        );

    expect($this->employee->fresh()->is_active)->toBeTrue();
});

it('denies regular users even with reactivate permission', function () {
    $role = Role::create([
        'name' => 'Sales Manager',
        'slug' => 'sales_manager',
    ]);

    $role->permissions()->attach(
        $this->reactivatePermission->id
    );

    $actor = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $actor->roles()->attach($role->id);

    $this->actingAs($actor)
        ->patch(route('settings.users.reactivate', $this->employee))
        ->assertForbidden();

    expect($this->employee->fresh()->is_active)->toBeFalse();
});

it('prevents reactivating another super admin', function () {
    $otherAdmin = User::factory()->create([
        'is_active' => false,
        'email_verified_at' => now(),
    ]);

    $otherAdmin->roles()->attach($this->adminRole->id);

    $this->actingAs($this->admin)
        ->patch(route('settings.users.reactivate', $otherAdmin))
        ->assertForbidden();

    expect($otherAdmin->fresh()->is_active)->toBeFalse();
});

it('requires permission to reactivate employees', function () {
    $this->adminRole->permissions()->detach(
        $this->reactivatePermission->id
    );

    $this->actingAs($this->admin)
        ->patch(route('settings.users.reactivate', $this->employee))
        ->assertForbidden();

    expect($this->employee->fresh()->is_active)->toBeFalse();
});

it('prevents super admin from modifying its own status', function () {
    $this->actingAs($this->admin)
        ->patch(route('settings.users.reactivate', $this->admin))
        ->assertForbidden();

    expect($this->admin->fresh()->is_active)->toBeTrue();
});

it('requires authentication to reactivate an employee', function () {
    $this->patch(route('settings.users.reactivate', $this->employee))
        ->assertRedirect(route('login'));

    expect($this->employee->fresh()->is_active)->toBeFalse();
});

it('records an audit log when an employee is reactivated', function () {
    $this->actingAs($this->admin)
        ->patch(route('settings.users.reactivate', $this->employee))
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status');

    $log = AuditLog::query()
        ->where('action', 'user.reactivated')
        ->where('subject_type', $this->employee->getMorphClass())
        ->where('subject_id', $this->employee->id)
        ->sole();

    expect($log->actor_id)->toBe($this->admin->id)
        ->and($log->subject->is($this->employee))->toBeTrue()
        ->and($log->old_values)->toBe([
            'is_active' => false,
        ])
        ->and($log->new_values)->toBe([
            'is_active' => true,
        ])
        ->and($this->employee->fresh()->is_active)->toBeTrue();

    $this->assertDatabaseCount('audit_logs', 1);
});

it('does not create duplicate audit logs for active employees', function () {
    $this->employee->forceFill([
        'is_active' => true,
    ])->save();

    $this->actingAs($this->admin)
        ->patch(route('settings.users.reactivate', $this->employee))
        ->assertRedirect()
        ->assertSessionHas(
            'status',
            'Akun karyawan sudah dalam keadaan aktif.'
        );

    expect($this->employee->fresh()->is_active)->toBeTrue();

    $this->assertDatabaseCount('audit_logs', 0);
});

it('records an authorization denial for unauthorized reactivation', function () {
    $actor = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($actor)
        ->patch(route('settings.users.reactivate', $this->employee))
        ->assertForbidden();

    expect($this->employee->fresh()->is_active)->toBeFalse();

    $this->assertDatabaseHas('audit_logs', [
        'actor_id' => $actor->id,
        'action' => 'authorization.denied',
    ]);
});

it('rolls back reactivation when audit logging fails', function () {
    $this->mock(AuditLogService::class)
        ->shouldReceive('recordUserAction')
        ->once()
        ->andThrow(new RuntimeException('Simulated audit failure'));

    $this->actingAs($this->admin)
        ->patch(route('settings.users.reactivate', $this->employee))
        ->assertStatus(500);

    expect($this->employee->fresh()->is_active)->toBeFalse();

    $this->assertDatabaseCount('audit_logs', 0);
});

it('preserves session version when an employee is reactivated', function () {
    $this->employee->forceFill([
        'is_active' => false,
        'session_version' => 5,
    ])->save();

    $this->actingAs($this->admin)
        ->patch(route('settings.users.reactivate', $this->employee))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $employee = $this->employee->fresh();

    expect($employee->is_active)->toBeTrue()
        ->and($employee->session_version)->toBe(5);
});
