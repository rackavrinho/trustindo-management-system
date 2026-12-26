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

it('requires an explicit access review when transferring a user to another department', function (): void {
    $purchasing = Department::query()->create(['code' => 'PURCHASING', 'name' => 'Purchasing', 'is_active' => true]);
    $userRole = Role::query()->create(['name' => 'User', 'slug' => 'user']);
    $userRole->permissions()->sync(collect(['customers.view', 'vendor_quotations.view'])->map(fn (string $slug) => Permission::query()->firstOrCreate(
        ['slug' => $slug], ['name' => $slug, 'module' => 'test'],
    )->getKey()));
    $this->employee->roles()->sync([$userRole->id]);
    $this->employee->configureModuleAccess(['sales', 'dashboard', 'accounting']);

    $this->actingAs($this->actor)->put(route('settings.users.update', $this->employee), [
        ...$this->payload,
        'department_id' => $purchasing->id,
        'position' => 'Procurement Specialist',
        'role_slug' => 'user',
        'module_access' => ['purchasing', 'dashboard', 'accounting'],
    ])->assertSessionHasErrors('department_transfer_reviewed');

    expect($this->employee->fresh()->position_id)->toBe($this->position->id)
        ->and($this->employee->fresh()->moduleAccessModules())->toEqualCanonicalizing(['sales', 'dashboard', 'accounting'])
        ->and(AuditLog::query()->where('action', 'user.updated')->exists())->toBeFalse();
});

it('transfers a user with reviewed module access, a matching position, and an auditable department change', function (): void {
    $purchasing = Department::query()->create(['code' => 'PURCHASING', 'name' => 'Purchasing', 'is_active' => true]);
    $userRole = Role::query()->create(['name' => 'User', 'slug' => 'user']);
    $userRole->permissions()->sync(collect(['customers.view', 'vendor_quotations.view'])->map(fn (string $slug) => Permission::query()->firstOrCreate(
        ['slug' => $slug], ['name' => $slug, 'module' => 'test'],
    )->getKey()));
    $this->employee->roles()->sync([$userRole->id]);
    $this->employee->configureModuleAccess(['sales', 'dashboard', 'accounting']);

    $this->actingAs($this->actor)->put(route('settings.users.update', $this->employee), [
        ...$this->payload,
        'department_id' => $purchasing->id,
        'position' => 'Procurement Specialist',
        'role_slug' => 'user',
        'module_access' => ['purchasing', 'dashboard', 'accounting'],
        'department_transfer_reviewed' => true,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $employee = $this->employee->fresh();
    expect($employee->position_id)->not->toBe($this->position->id)
        ->and($employee->position?->department_id)->toBe($purchasing->id)
        ->and($employee->moduleAccessModules())->toEqualCanonicalizing(['purchasing', 'dashboard', 'accounting'])
        ->and($employee->hasPermission('customers.view'))->toBeFalse()
        ->and($employee->hasPermission('vendor_quotations.view'))->toBeTrue()
        ->and($employee->hasPermission('vendor_quotations.create'))->toBeFalse()
        ->and($employee->session_version)->toBe(3)
        ->and(AuditLog::query()->where('action', 'user.updated')->sole()->old_values)->toHaveKey('department_id', $this->department->id)
        ->and(AuditLog::query()->where('action', 'user.updated')->sole()->new_values)->toHaveKey('department_id', $purchasing->id);
});

it('transfers a user from Purchasing back to Sales and applies the approved access on the next request', function (): void {
    $purchasing = Department::query()->create(['code' => 'PURCHASING', 'name' => 'Purchasing', 'is_active' => true]);
    $purchasingPosition = Position::query()->create([
        'department_id' => $purchasing->id,
        'code' => 'PURCHASING-STAFF',
        'name' => 'Purchasing Staff',
        'is_active' => true,
    ]);
    $userRole = Role::query()->create(['name' => 'User', 'slug' => 'user']);
    $userRole->permissions()->sync(collect(['customers.view', 'vendor_quotations.view'])->map(fn (string $slug) => Permission::query()->firstOrCreate(
        ['slug' => $slug], ['name' => $slug, 'module' => 'test'],
    )->getKey()));
    $this->employee->roles()->sync([$userRole->id]);
    $this->employee->forceFill(['position_id' => $purchasingPosition->id])->save();
    $this->employee->configureModuleAccess(['purchasing', 'dashboard', 'accounting']);

    $this->actingAs($this->actor)->put(route('settings.users.update', $this->employee), [
        ...$this->payload,
        'role_slug' => 'user',
        'module_access' => ['sales', 'dashboard', 'accounting'],
        'department_transfer_reviewed' => true,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $transferred = $this->employee->fresh();
    expect($transferred->position?->department_id)->toBe($this->department->id)
        ->and($transferred->moduleAccessModules())->toEqualCanonicalizing(['sales', 'dashboard', 'accounting'])
        ->and($transferred->hasPermission('customers.view'))->toBeTrue()
        ->and($transferred->hasPermission('vendor_quotations.view'))->toBeFalse()
        ->and($transferred->session_version)->toBe(3);
});

it('updates an Admin department transfer only with matching module access and department scope', function (): void {
    $purchasing = Department::query()->create(['code' => 'PURCHASING', 'name' => 'Purchasing', 'is_active' => true]);
    $adminRole = $this->businessRole;
    $adminRole->permissions()->sync(collect(['customers.view', 'vendor_quotations.view'])->map(fn (string $slug) => Permission::query()->firstOrCreate(
        ['slug' => $slug], ['name' => $slug, 'module' => 'test'],
    )->getKey()));
    $this->employee->roles()->sync([$adminRole->id]);
    $this->employee->configureModuleAccess(['sales', 'dashboard', 'purchasing']);
    $this->employee->departmentAccessScopes()->sync([$this->department->id]);

    $this->actingAs($this->actor)->put(route('settings.users.update', $this->employee), [
        ...$this->payload,
        'department_id' => $purchasing->id,
        'position' => 'Purchasing Manager',
        'role_slug' => 'admin',
        'module_access' => ['purchasing', 'dashboard'],
        'department_access' => [$purchasing->id],
        'department_transfer_reviewed' => true,
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($this->employee->fresh()->position?->department_id)->toBe($purchasing->id)
        ->and($this->employee->fresh()->moduleAccessModules())->toEqualCanonicalizing(['purchasing', 'dashboard'])
        ->and($this->employee->fresh()->departmentAccessScopes()->pluck('departments.id')->map(fn ($id) => (int) $id)->all())->toBe([$purchasing->id])
        ->and($this->employee->fresh()->hasPermission('customers.view'))->toBeFalse()
        ->and($this->employee->fresh()->hasPermission('vendor_quotations.view'))->toBeTrue();
});

it('preserves an Admin department scope when an unchanged profile update omits the scope field', function (): void {
    $adminRole = $this->businessRole;
    $adminRole->permissions()->sync(collect(['customers.view'])->map(fn (string $slug) => Permission::query()->firstOrCreate(
        ['slug' => $slug], ['name' => $slug, 'module' => 'test'],
    )->getKey()));
    $this->employee->roles()->sync([$adminRole->id]);
    $this->employee->configureModuleAccess(['sales', 'dashboard']);
    $this->employee->departmentAccessScopes()->sync([$this->department->id]);

    $this->actingAs($this->actor)->put(route('settings.users.update', $this->employee), [
        ...$this->payload,
        'role_slug' => 'admin',
        'module_access' => ['sales', 'dashboard'],
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($this->employee->fresh()->departmentAccessScopes()->pluck('departments.id')->map(fn ($id): int => (int) $id)->all())
        ->toBe([$this->department->id]);
});

it('requires an explicit confirmation when the new department module is intentionally omitted', function (): void {
    $purchasing = Department::query()->create(['code' => 'PURCHASING', 'name' => 'Purchasing', 'is_active' => true]);
    $userRole = Role::query()->create(['name' => 'User', 'slug' => 'user']);
    $this->employee->roles()->sync([$userRole->id]);
    $this->employee->configureModuleAccess(['sales', 'dashboard']);
    $payload = [
        ...$this->payload,
        'department_id' => $purchasing->id,
        'position' => 'Procurement Specialist',
        'role_slug' => 'user',
        'module_access' => ['dashboard'],
        'department_transfer_reviewed' => true,
    ];

    $this->actingAs($this->actor)->put(route('settings.users.update', $this->employee), $payload)
        ->assertSessionHasErrors('department_module_omission_confirmed');

    $this->put(route('settings.users.update', $this->employee), [
        ...$payload,
        'department_module_omission_confirmed' => true,
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($this->employee->fresh()->moduleAccessModules())->toBe(['dashboard'])
        ->and($this->employee->fresh()->hasPermission('vendor_quotations.view'))->toBeFalse();
});

it('restores the existing module access when the department remains unchanged', function (): void {
    $this->employee->configureModuleAccess(['sales', 'dashboard', 'accounting']);

    $this->actingAs($this->actor)->put(route('settings.users.update', $this->employee), [
        ...$this->payload,
        'module_access' => ['sales', 'dashboard', 'accounting'],
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($this->employee->fresh()->moduleAccessModules())->toEqualCanonicalizing(['sales', 'dashboard', 'accounting']);
});

it('does not configure module access as a side effect of an unchanged department profile update', function (): void {
    $userRole = Role::query()->create(['name' => 'User', 'slug' => 'user']);
    $this->employee->roles()->sync([$userRole->id]);
    $this->employee->forceFill(['module_access_configured' => false])->save();

    $this->actingAs($this->actor)->put(route('settings.users.update', $this->employee), [
        ...$this->payload,
        'role_slug' => 'user',
        'name' => 'Budi Updated',
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($this->employee->fresh()->module_access_configured)->toBeFalse()
        ->and($this->employee->fresh()->moduleAccessModules())->toBe([])
        ->and($this->employee->fresh()->hasPermission('customers.view'))->toBeFalse();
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
