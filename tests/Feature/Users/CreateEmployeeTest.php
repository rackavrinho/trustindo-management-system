<?php

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Permission;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->department = Department::create([
        'code' => 'SALES',
        'name' => 'Sales',
    ]);

    $this->position = Position::create([
        'department_id' => $this->department->id,
        'code' => 'SALES-STAFF',
        'name' => 'Sales Staff',
    ]);

    $this->staffRole = Role::create([
        'name' => 'Sales Staff',
        'slug' => 'sales_staff',
    ]);

    $this->adminRole = Role::create([
        'name' => 'Super Admin',
        'slug' => 'super_admin',
    ]);

    $this->adminRole->forceFill([
        'is_system' => true,
    ])->save();

    $permission = Permission::create([
        'name' => 'Create Users',
        'slug' => 'users.create',
        'module' => 'users',
    ]);

    $assignRoles = Permission::create([
        'name' => 'Assign Roles',
        'slug' => 'roles.assign',
        'module' => 'roles',
    ]);

    $this->adminRole->permissions()->attach([$permission->id, $assignRoles->id]);

    $this->admin = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->admin->roles()->attach($this->adminRole->id);
});

it('allows super admin to create an employee', function () {
    $this->actingAs($this->admin)
        ->post(route('settings.users.store'), [
            'name' => 'Test Employee',
            'email' => 'employee@example.com',
            'department_id' => $this->department->id,
            'position_id' => $this->position->id,
            'role_ids' => [$this->staffRole->id],
            'module_access_action' => 'configure',
            'module_access' => ['sales'],
            'is_active' => false,
            'created_by' => 999,
            'email_verified_at' => now()->toISOString(),
            'session_version' => 99,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $employee = User::where('email', 'employee@example.com')->firstOrFail();

    expect($employee->is_active)->toBeTrue()
        ->and($employee->position_id)->toBe($this->position->id)
        ->and($employee->created_by)->toBe($this->admin->id)
        ->and($employee->email_verified_at)->toBeNull()
        ->and($employee->session_version)->toBe(0)
        ->and($employee->hasRole('sales_staff'))->toBeTrue();
});

it('requires explicit role assignment permission before creating an employee', function () {
    $this->adminRole->permissions()->detach(
        Permission::query()->where('slug', 'roles.assign')->value('id')
    );

    $this->actingAs($this->admin)
        ->post(route('settings.users.store'), [
            'name' => 'No Role Authority',
            'email' => 'no-role-authority@example.com',
            'department_id' => $this->department->id,
            'position_id' => $this->position->id,
            'role_ids' => [$this->staffRole->id],
            'module_access_action' => 'configure',
            'module_access' => [],
        ])
        ->assertForbidden();

    $this->assertDatabaseMissing('users', ['email' => 'no-role-authority@example.com']);
});

it('rejects module keys outside the supported purchasing sales and accounting restrictions', function () {
    $this->actingAs($this->admin)
        ->post(route('settings.users.store'), [
            'name' => 'Invalid Module',
            'email' => 'invalid-module@example.com',
            'department_id' => $this->department->id,
            'position_id' => $this->position->id,
            'role_ids' => [$this->staffRole->id],
            'module_access_action' => 'configure',
            'module_access' => ['settings'],
        ])
        ->assertSessionHasErrors('module_access.0');

    $this->assertDatabaseMissing('users', ['email' => 'invalid-module@example.com']);
});

it('rejects duplicate employee email addresses', function () {
    Notification::fake();

    User::factory()->create([
        'email' => 'duplicate@example.com',
    ]);

    $this->actingAs($this->admin)
        ->post(route('settings.users.store'), [
            'name' => 'Duplicate Employee',
            'email' => 'duplicate@example.com',
            'department_id' => $this->department->id,
            'position_id' => $this->position->id,
            'role_ids' => [$this->staffRole->id],
            'module_access_action' => 'configure',
            'module_access' => ['sales'],
        ])
        ->assertSessionHasErrors('email');

    $this->assertDatabaseCount('users', 2);
    Notification::assertNothingSent();
});

it('prevents regular users from creating employees', function () {
    $user = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $user->roles()->attach($this->staffRole->id);

    $this->actingAs($user)
        ->post(route('settings.users.store'), [
            'name' => 'Unauthorized Employee',
            'email' => 'unauthorized@example.com',
            'password' => 'SecurePass123!',
            'password_confirmation' => 'SecurePass123!',
            'department_id' => $this->department->id,
            'position_id' => $this->position->id,
            'role_ids' => [$this->staffRole->id],
            'module_access_action' => 'configure',
            'module_access' => ['sales'],
        ])
        ->assertForbidden();

    $this->assertDatabaseMissing('users', [
        'email' => 'unauthorized@example.com',
    ]);
});

it('prevents assigning a system role through employee creation', function () {
    $this->actingAs($this->admin)
        ->post(route('settings.users.store'), [
            'name' => 'New Administrator',
            'email' => 'newadmin@example.com',
            'password' => 'SecurePass123!',
            'password_confirmation' => 'SecurePass123!',
            'department_id' => $this->department->id,
            'position_id' => $this->position->id,
            'role_ids' => [$this->adminRole->id],
            'module_access_action' => 'configure',
            'module_access' => [],
        ])
        ->assertSessionHasErrors('role_ids.0');

    $this->assertDatabaseMissing('users', [
        'email' => 'newadmin@example.com',
    ]);
});

it('prevents assigning the super admin role even if it is not marked as a system role', function () {
    Notification::fake();

    $this->adminRole->forceFill(['is_system' => false])->save();

    $this->actingAs($this->admin)
        ->post(route('settings.users.store'), [
            'name' => 'Escalated Employee',
            'email' => 'escalated.employee@example.com',
            'department_id' => $this->department->id,
            'position_id' => $this->position->id,
            'role_ids' => [$this->adminRole->id],
            'module_access_action' => 'configure',
            'module_access' => [],
        ])
        ->assertSessionHasErrors('role_ids.0');

    $this->assertDatabaseMissing('users', [
        'email' => 'escalated.employee@example.com',
    ]);

    Notification::assertNothingSent();
});

it('rejects positions from another department', function () {
    $otherDepartment = Department::create([
        'code' => 'ACCOUNTING',
        'name' => 'Accounting',
    ]);

    $this->actingAs($this->admin)
        ->post(route('settings.users.store'), [
            'name' => 'Invalid Employee',
            'email' => 'invalid@example.com',
            'password' => 'SecurePass123!',
            'password_confirmation' => 'SecurePass123!',
            'department_id' => $otherDepartment->id,
            'position_id' => $this->position->id,
            'role_ids' => [$this->staffRole->id],
            'module_access_action' => 'configure',
            'module_access' => ['sales'],
        ])
        ->assertSessionHasErrors('position_id');

    $this->assertDatabaseMissing('users', [
        'email' => 'invalid@example.com',
    ]);
});

it('sends a password setup link to the new employee', function () {
    Notification::fake();

    $this->actingAs($this->admin)
        ->post(route('settings.users.store'), [
            'name' => 'New Employee',
            'email' => 'newemployee@example.com',
            'department_id' => $this->department->id,
            'position_id' => $this->position->id,
            'role_ids' => [$this->staffRole->id],
            'module_access_action' => 'configure',
            'module_access' => ['sales'],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status');

    $employee = User::where(
        'email',
        'newemployee@example.com'
    )->firstOrFail();

    expect($employee->is_active)->toBeTrue()
        ->and($employee->email_verified_at)->toBeNull()
        ->and($employee->hasRole('sales_staff'))->toBeTrue();

    Notification::assertSentTo(
        $employee,
        ResetPassword::class
    );
});

it('records an audit log when super admin creates an employee', function () {
    Notification::fake();

    $this->actingAs($this->admin)
        ->post(route('settings.users.store'), [
            'name' => 'Audit Employee',
            'email' => 'audit.employee@example.com',
            'department_id' => $this->department->id,
            'position_id' => $this->position->id,
            'role_ids' => [$this->staffRole->id],
            'module_access_action' => 'configure',
            'module_access' => ['sales'],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status');

    $employee = User::where(
        'email',
        'audit.employee@example.com'
    )->firstOrFail();

    $log = AuditLog::query()
        ->where('action', 'user.created')
        ->where('subject_type', $employee->getMorphClass())
        ->where('subject_id', $employee->id)
        ->sole();

    expect($log->actor_id)->toBe($this->admin->id)
        ->and($log->subject->is($employee))->toBeTrue()
        ->and($log->old_values)->toBeNull()
        ->and($log->new_values)->toEqual([
            'name' => 'Audit Employee',
            'email' => 'audit.employee@example.com',
            'position_id' => $this->position->id,
            'role_ids' => [$this->staffRole->id],
            'is_active' => true,
            'module_access_configured' => true,
            'module_access' => ['sales'],
        ])
        ->and(array_key_exists('password', $log->new_values))
        ->toBeFalse();

    $this->assertDatabaseCount('audit_logs', 1);
});

it('rolls back employee creation when audit logging fails', function () {
    Notification::fake();

    $this->mock(AuditLogService::class)
        ->shouldReceive('recordUserAction')
        ->once()
        ->andThrow(new RuntimeException('Simulated audit failure'));

    $this->actingAs($this->admin)
        ->post(route('settings.users.store'), [
            'name' => 'Rollback Employee',
            'email' => 'rollback.employee@example.com',
            'department_id' => $this->department->id,
            'position_id' => $this->position->id,
            'role_ids' => [$this->staffRole->id],
            'module_access_action' => 'configure',
            'module_access' => ['sales'],
        ])
        ->assertStatus(500);

    $this->assertDatabaseMissing('users', [
        'email' => 'rollback.employee@example.com',
    ]);

    $this->assertDatabaseCount('audit_logs', 0);

    Notification::assertNothingSent();
});
