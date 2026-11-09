<?php

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Permission;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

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

    $this->updatePermission = Permission::create([
        'name' => 'Update Users',
        'slug' => 'users.update',
        'module' => 'users',
    ]);

    $this->assignPermission = Permission::create([
        'name' => 'Assign Roles',
        'slug' => 'roles.assign',
        'module' => 'roles',
    ]);

    $this->adminRole->permissions()->attach([
        $this->updatePermission->id,
        $this->assignPermission->id,
    ]);

    $this->admin->roles()->attach($this->adminRole->id);

    $this->staffRole = Role::create([
        'name' => 'Sales Staff',
        'slug' => 'sales_staff',
    ]);

    $this->managerRole = Role::create([
        'name' => 'Sales Manager',
        'slug' => 'sales_manager',
    ]);

    $department = Department::create([
        'code' => 'SALES',
        'name' => 'Sales',
    ]);

    $this->position = Position::create([
        'department_id' => $department->id,
        'code' => 'SALES-STAFF',
        'name' => 'Sales Staff',
    ]);

    $this->employee = User::factory()->create([
        'name' => 'Budi Santoso',
        'email' => 'budi@example.com',
        'position_id' => $this->position->id,
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->employee->roles()->attach($this->staffRole->id);

    $this->payload = [
        'name' => 'Budi Santoso',
        'email' => 'budi@example.com',
        'department_id' => $department->id,
        'position_id' => $this->position->id,
        'role_ids' => [$this->managerRole->id],
    ];
});

it('allows super admin to update employee and roles', function () {
    $this->actingAs($this->admin)
        ->put(
            route('settings.users.update', $this->employee),
            array_replace($this->payload, [
                'name' => 'Budi Updated',
            ])
        )
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status');

    $employee = $this->employee->fresh();

    expect($employee->name)->toBe('Budi Updated')
        ->and($employee->hasRole('sales_manager'))->toBeTrue()
        ->and($employee->hasRole('sales_staff'))->toBeFalse()
        ->and($employee->hasVerifiedEmail())->toBeTrue();
});

it('rejects duplicate emails and protected account fields in employee updates', function () {
    $originalPassword = $this->employee->password;

    $this->actingAs($this->admin)
        ->put(
            route('settings.users.update', $this->employee),
            array_replace($this->payload, [
                'email' => $this->admin->email,
                'password' => 'AttackerPassword123!',
                'is_active' => false,
                'created_by' => $this->admin->id,
                'email_verified_at' => now()->toISOString(),
            ])
        )
        ->assertSessionHasErrors([
            'email',
            'password',
            'is_active',
            'created_by',
            'email_verified_at',
        ]);

    $employee = $this->employee->fresh();

    expect($employee->email)->toBe('budi@example.com')
        ->and($employee->password)->toBe($originalPassword)
        ->and($employee->is_active)->toBeTrue()
        ->and($employee->created_by)->toBeNull()
        ->and($employee->hasVerifiedEmail())->toBeTrue()
        ->and($employee->hasRole('sales_staff'))->toBeTrue();

    $this->assertDatabaseCount('audit_logs', 0);
});

it('ignores unvalidated session and two factor fields in employee updates', function () {
    $this->actingAs($this->admin)
        ->put(
            route('settings.users.update', $this->employee),
            array_replace($this->payload, [
                'session_version' => 999,
                'two_factor_secret' => 'attacker-controlled-secret',
                'two_factor_recovery_codes' => 'attacker-controlled-codes',
            ])
        )
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $employee = $this->employee->fresh();

    expect($employee->session_version)->toBe(0)
        ->and($employee->two_factor_secret)->toBeNull()
        ->and($employee->two_factor_recovery_codes)->toBeNull();
});

it('requires email reverification when email changes', function () {
    Notification::fake();

    $this->actingAs($this->admin)
        ->put(
            route('settings.users.update', $this->employee),
            array_replace($this->payload, [
                'email' => 'NEW@EXAMPLE.COM',
            ])
        )
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status');

    $employee = $this->employee->fresh();

    expect($employee->email)->toBe('new@example.com')
        ->and($employee->hasVerifiedEmail())->toBeFalse();

    Notification::assertSentTo($employee, VerifyEmail::class);
});

it('denies regular users even if they have update permissions', function () {
    $actor = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->managerRole->permissions()->attach([
        $this->updatePermission->id,
        $this->assignPermission->id,
    ]);

    $actor->roles()->attach($this->managerRole->id);

    $this->actingAs($actor)
        ->put(
            route('settings.users.update', $this->employee),
            $this->payload
        )
        ->assertForbidden();

    expect($this->employee->fresh()->hasRole('sales_staff'))
        ->toBeTrue();
});

it('prevents assigning the super admin role', function () {
    $this->actingAs($this->admin)
        ->put(
            route('settings.users.update', $this->employee),
            array_replace($this->payload, [
                'role_ids' => [$this->adminRole->id],
            ])
        )
        ->assertSessionHasErrors('role_ids.0');

    expect($this->employee->fresh()->hasRole('super_admin'))
        ->toBeFalse();
});

it('prevents modifying the super admin account', function () {
    $this->actingAs($this->admin)
        ->put(
            route('settings.users.update', $this->admin),
            $this->payload
        )
        ->assertForbidden();
});

it('requires permission to assign roles', function () {
    $this->adminRole->permissions()->detach(
        $this->assignPermission->id
    );

    $this->actingAs($this->admin)
        ->put(
            route('settings.users.update', $this->employee),
            $this->payload
        )
        ->assertForbidden();
});

it('records an audit log when employee data and roles change', function () {
    $this->actingAs($this->admin)
        ->put(
            route('settings.users.update', $this->employee),
            array_replace($this->payload, [
                'name' => 'Budi Updated',
            ])
        )
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status');

    $log = AuditLog::query()
        ->where('action', 'user.updated')
        ->where('subject_type', $this->employee->getMorphClass())
        ->where('subject_id', $this->employee->id)
        ->sole();

    expect($log->actor_id)->toBe($this->admin->id)
        ->and($log->old_values)->toBe([
            'name' => 'Budi Santoso',
            'role_ids' => [$this->staffRole->id],
        ])
        ->and($log->new_values)->toBe([
            'name' => 'Budi Updated',
            'role_ids' => [$this->managerRole->id],
        ]);

    $this->assertDatabaseCount('audit_logs', 1);
});

it('records an audit log when employee email changes', function () {
    Notification::fake();

    $this->actingAs($this->admin)
        ->put(
            route('settings.users.update', $this->employee),
            array_replace($this->payload, [
                'email' => 'newbudi@example.com',
                'role_ids' => [$this->staffRole->id],
            ])
        )
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status');

    $log = AuditLog::query()
        ->where('action', 'user.updated')
        ->sole();

    expect($log->old_values)->toBe([
        'email' => 'budi@example.com',
    ])->and($log->new_values)->toBe([
        'email' => 'newbudi@example.com',
    ])->and($this->employee->fresh()->hasVerifiedEmail())
        ->toBeFalse();

    $this->assertDatabaseCount('audit_logs', 1);
});

it('does not create an audit log when employee data is unchanged', function () {
    $this->actingAs($this->admin)
        ->put(
            route('settings.users.update', $this->employee),
            array_replace($this->payload, [
                'role_ids' => [$this->staffRole->id],
            ])
        )
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($this->employee->fresh()->hasRole('sales_staff'))
        ->toBeTrue();

    $this->assertDatabaseCount('audit_logs', 0);
});

it('rolls back employee updates when audit logging fails', function () {
    $this->mock(AuditLogService::class)
        ->shouldReceive('recordUserAction')
        ->once()
        ->andThrow(new RuntimeException('Simulated audit failure'));

    $this->actingAs($this->admin)
        ->put(
            route('settings.users.update', $this->employee),
            array_replace($this->payload, [
                'name' => 'Budi After Failure',
            ])
        )
        ->assertStatus(500);

    $employee = $this->employee->fresh();

    expect($employee->name)->toBe('Budi Santoso')
        ->and($employee->hasRole('sales_staff'))->toBeTrue()
        ->and($employee->hasRole('sales_manager'))->toBeFalse();

    $this->assertDatabaseCount('audit_logs', 0);
});
