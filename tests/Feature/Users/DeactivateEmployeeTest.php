
<?php

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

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

    $this->deactivatePermission = Permission::create([
        'name' => 'Deactivate Users',
        'slug' => 'users.deactivate',
        'module' => 'users',
    ]);

    $this->adminRole->permissions()->attach(
        $this->deactivatePermission->id
    );

    $this->admin = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->admin->roles()->attach($this->adminRole->id);

    $this->employee = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);
});

it('allows super admin to deactivate an employee', function () {
    $this->actingAs($this->admin)
        ->patch(route('settings.users.deactivate', $this->employee))
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status');

    expect($this->employee->fresh()->is_active)->toBeFalse();

    $this->assertDatabaseHas('users', [
        'id' => $this->employee->id,
        'is_active' => false,
    ]);
});

it('denies regular users even with deactivate permission', function () {
    $role = Role::create([
        'name' => 'Sales Manager',
        'slug' => 'sales_manager',
    ]);

    $role->permissions()->attach(
        $this->deactivatePermission->id
    );

    $actor = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $actor->roles()->attach($role->id);

    $this->actingAs($actor)
        ->patch(route('settings.users.deactivate', $this->employee))
        ->assertForbidden();

    expect($this->employee->fresh()->is_active)->toBeTrue();
});

it('prevents super admin from deactivating itself', function () {
    $this->actingAs($this->admin)
        ->patch(route('settings.users.deactivate', $this->admin))
        ->assertForbidden();

    expect($this->admin->fresh()->is_active)->toBeTrue();
});

it('prevents deactivating another super admin', function () {
    $otherAdmin = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $otherAdmin->roles()->attach($this->adminRole->id);

    $this->actingAs($this->admin)
        ->patch(route('settings.users.deactivate', $otherAdmin))
        ->assertForbidden();

    expect($otherAdmin->fresh()->is_active)->toBeTrue();
});

it('requires permission to deactivate an employee', function () {
    $this->adminRole->permissions()->detach(
        $this->deactivatePermission->id
    );

    $this->actingAs($this->admin)
        ->patch(route('settings.users.deactivate', $this->employee))
        ->assertForbidden();

    expect($this->employee->fresh()->is_active)->toBeTrue();
});

it('handles an already inactive employee', function () {
    $this->employee->forceFill([
        'is_active' => false,
    ])->save();

    $this->actingAs($this->admin)
        ->patch(route('settings.users.deactivate', $this->employee))
        ->assertRedirect()
        ->assertSessionHas(
            'status',
            'Akun karyawan sudah dalam keadaan nonaktif.'
        );

    expect($this->employee->fresh()->is_active)->toBeFalse();
});

it('blocks a deactivated employee on the next request', function () {
    $this->actingAs($this->admin)
        ->patch(route('settings.users.deactivate', $this->employee))
        ->assertRedirect();

    $this->actingAs($this->employee->fresh())
        ->get(route('dashboard'))
        ->assertRedirect();

    $this->assertGuest();
});

it('records an audit log when an employee is deactivated', function () {
    $this->actingAs($this->admin)
        ->patch(route('settings.users.deactivate', $this->employee))
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status');

    $log = AuditLog::query()
        ->where('action', 'user.deactivated')
        ->where('subject_type', $this->employee->getMorphClass())
        ->where('subject_id', $this->employee->id)
        ->sole();

    expect($log->actor_id)->toBe($this->admin->id)
        ->and($log->subject->is($this->employee))->toBeTrue()
        ->and($log->old_values)->toBe([
            'is_active' => true,
        ])
        ->and($log->new_values)->toBe([
            'is_active' => false,
        ])
        ->and($this->employee->fresh()->is_active)->toBeFalse();

    $this->assertDatabaseCount('audit_logs', 1);
});

it('does not create duplicate audit logs for inactive employees', function () {
    $this->employee->forceFill([
        'is_active' => false,
    ])->save();

    $this->actingAs($this->admin)
        ->patch(route('settings.users.deactivate', $this->employee))
        ->assertRedirect()
        ->assertSessionHas(
            'status',
            'Akun karyawan sudah dalam keadaan nonaktif.'
        );

    expect($this->employee->fresh()->is_active)->toBeFalse();

    $this->assertDatabaseCount('audit_logs', 0);
});

it('records an authorization denial for unauthorized deactivation', function () {
    $employee = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($employee)
        ->patch(route('settings.users.deactivate', $this->employee))
        ->assertForbidden();

    expect($this->employee->fresh()->is_active)->toBeTrue();

    $this->assertDatabaseHas('audit_logs', [
        'actor_id' => $employee->id,
        'action' => 'authorization.denied',
    ]);
});

it('rolls back deactivation when audit logging fails', function () {
    $this->mock(AuditLogService::class)
        ->shouldReceive('recordUserAction')
        ->once()
        ->andThrow(new RuntimeException('Simulated audit failure'));

    $this->actingAs($this->admin)
        ->patch(route('settings.users.deactivate', $this->employee))
        ->assertStatus(500);

    $employee = $this->employee->fresh();

    expect($employee->is_active)->toBeTrue()
        ->and($employee->session_version)->toBe(0);

    $this->assertDatabaseCount('audit_logs', 0);
});

it('increments session version when an employee is deactivated', function () {
    expect($this->employee->fresh()->session_version)->toBe(0);

    $this->actingAs($this->admin)
        ->patch(route('settings.users.deactivate', $this->employee))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $employee = $this->employee->fresh();

    expect($employee->is_active)->toBeFalse()
        ->and($employee->session_version)->toBe(1);
});

it('does not increment session version for an already inactive employee', function () {
    $this->employee->forceFill([
        'is_active' => false,
        'session_version' => 3,
    ])->save();

    $this->actingAs($this->admin)
        ->patch(route('settings.users.deactivate', $this->employee))
        ->assertRedirect();

    $employee = $this->employee->fresh();

    expect($employee->is_active)->toBeFalse()
        ->and($employee->session_version)->toBe(3);
});

it('rotates remember token when an employee is deactivated', function () {
    $this->employee->forceFill([
        'remember_token' => Str::random(60),
    ])->save();

    $oldToken = $this->employee->getRememberToken();

    $this->actingAs($this->admin)
        ->patch(route('settings.users.deactivate', $this->employee))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $employee = $this->employee->fresh();

    expect($employee->is_active)->toBeFalse()
        ->and($employee->session_version)->toBe(1)
        ->and($employee->getRememberToken())->not->toBe($oldToken);
});

it('invalidates pending password reset tokens on deactivation', function () {
    $broker = Password::broker(config('fortify.passwords'));

    $token = $broker->createToken($this->employee);

    expect($broker->tokenExists($this->employee, $token))->toBeTrue();

    $this->actingAs($this->admin)
        ->patch(route('settings.users.deactivate', $this->employee))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($broker->tokenExists($this->employee, $token))->toBeFalse()
        ->and($this->employee->fresh()->is_active)->toBeFalse();
});
