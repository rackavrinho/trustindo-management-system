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

beforeEach(function (): void {
    $this->withoutVite();
    config()->set('fortify.email_verification_enabled', true);
    $this->department = Department::query()->create(['code' => 'SALES', 'name' => 'Sales', 'is_active' => true]);
    $this->position = Position::query()->create(['department_id' => $this->department->id, 'code' => 'SALES-STAFF', 'name' => 'Sales Staff', 'is_active' => true]);
    $this->adminRole = Role::query()->create(['name' => 'Super Admin', 'slug' => 'super_admin']);
    $this->legacyRole = Role::query()->create(['name' => 'Sales Staff', 'slug' => 'sales_staff']);
    $this->businessRole = Role::query()->create(['name' => 'Admin', 'slug' => 'admin']);
    $this->actor = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->actor->roles()->attach($this->adminRole);
    foreach (['users.update', 'roles.assign'] as $slug) {
        $permission = Permission::query()->create(['name' => $slug, 'slug' => $slug, 'module' => 'users']);
        $this->adminRole->permissions()->attach($permission);
    }
    $this->employee = User::factory()->create([
        'name' => 'Budi Santoso', 'email' => 'budi@example.com', 'position_id' => $this->position->id,
        'is_active' => true, 'email_verified_at' => now(), 'session_version' => 2,
    ]);
    $this->employee->roles()->attach($this->legacyRole);
    $this->payload = ['name' => 'Budi Santoso', 'email' => 'budi@example.com', 'department_id' => $this->department->id, 'position' => 'Sales Staff'];
});

it('updates a single business role and invalidates the affected user session', function (): void {
    $this->actingAs($this->actor)->put(route('settings.users.update', $this->employee), [...$this->payload, 'name' => 'Budi Updated', 'role_slug' => 'admin', 'module_access' => ['sales']])
        ->assertRedirect()->assertSessionHasNoErrors();

    expect($this->employee->fresh()->name)->toBe('Budi Updated')
        ->and($this->employee->fresh()->hasRole('admin'))->toBeTrue()
        ->and($this->employee->fresh()->hasRole('sales_staff'))->toBeFalse()
        ->and($this->employee->fresh()->session_version)->toBe(3)
        ->and($this->employee->fresh()->hasVerifiedEmail())->toBeTrue()
        ->and($this->employee->fresh()->moduleAccessModules())->toBe(['sales']);
});

it('rejects direct module scope, multi-role, password, and protected account fields', function (): void {
    $password = $this->employee->password;
    $this->actingAs($this->actor)->put(route('settings.users.update', $this->employee), [...$this->payload,
        'role_ids' => [$this->businessRole->id], 'module_access' => ['settings'], 'password' => 'AttackerPassword123!',
        'is_active' => false, 'created_by' => $this->actor->id, 'email_verified_at' => now()->toISOString(),
    ])->assertSessionHasErrors(['role_ids', 'module_access.0', 'password', 'is_active', 'created_by', 'email_verified_at']);
    expect($this->employee->fresh()->password)->toBe($password)->and($this->employee->fresh()->is_active)->toBeTrue();
});

it('requires verification and notifies the user when an administrator changes the email', function (): void {
    Notification::fake();
    $this->actingAs($this->actor)->put(route('settings.users.update', $this->employee), [...$this->payload, 'email' => 'NEW@EXAMPLE.COM'])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($this->employee->fresh()->email)->toBe('new@example.com')->and($this->employee->fresh()->hasVerifiedEmail())->toBeFalse();
    Notification::assertSentTo($this->employee->fresh(), VerifyEmail::class);
});

it('does not notify or block access after an email change when verification is disabled', function (): void {
    config()->set('fortify.email_verification_enabled', false);
    Notification::fake();

    $this->actingAs($this->actor)->put(route('settings.users.update', $this->employee), [...$this->payload, 'email' => 'new@example.com'])
        ->assertRedirect()->assertSessionHasNoErrors();

    expect($this->employee->fresh()->email_verified_at)->toBeNull();
    Notification::assertNothingSent();

    $this->post(route('logout'));
    $this->post(route('login.store'), [
        'email' => 'new@example.com',
        'password' => 'password',
    ])->assertRedirect();
    $this->assertAuthenticatedAs($this->employee->fresh());
    $this->get(route('dashboard'))->assertOk();
});

it('preserves legacy role and existing module scope when profile fields change', function (): void {
    $this->employee->configureModuleAccess(['sales']);
    $this->actingAs($this->actor)->put(route('settings.users.update', $this->employee), [...$this->payload, 'position' => 'Sales Manager'])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($this->employee->fresh()->hasRole('sales_staff'))->toBeTrue()
        ->and($this->employee->fresh()->moduleAccessModules())->toBe(['sales'])
        ->and($this->employee->fresh()->session_version)->toBe(3);
});

it('denies regular users and prevents changes to Super Admin accounts', function (): void {
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $user->roles()->attach($this->businessRole);
    $this->actingAs($user)->put(route('settings.users.update', $this->employee), $this->payload)->assertForbidden();
    $this->actingAs($this->actor)->put(route('settings.users.update', $this->actor), $this->payload)->assertForbidden();
});

it('records changes without secrets and rolls back if the audit write fails', function (): void {
    $this->actingAs($this->actor)->put(route('settings.users.update', $this->employee), [...$this->payload, 'name' => 'Budi Updated'])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect(AuditLog::query()->where('action', 'user.updated')->sole()->new_values)->toHaveKey('name', 'Budi Updated');

    $this->mock(AuditLogService::class)->shouldReceive('recordUserAction')->once()->andThrow(new RuntimeException('audit failure'));
    $this->actingAs($this->actor)->put(route('settings.users.update', $this->employee), [...$this->payload, 'name' => 'Rollback'])
        ->assertStatus(500);
    expect($this->employee->fresh()->name)->toBe('Budi Updated');
});
