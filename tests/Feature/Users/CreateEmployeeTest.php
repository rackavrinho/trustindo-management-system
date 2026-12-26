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
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withoutVite();
    config()->set('fortify.email_verification_enabled', true);
    $this->department = Department::query()->create(['code' => 'SALES', 'name' => 'Sales', 'is_active' => true]);
    $this->adminRole = Role::query()->create(['name' => 'Super Admin', 'slug' => 'super_admin']);
    $this->actor = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $this->actor->roles()->attach($this->adminRole);
    foreach (['users.create', 'users.view', 'roles.assign'] as $slug) {
        $permission = Permission::query()->create(['name' => $slug, 'slug' => $slug, 'module' => 'users']);
        $this->adminRole->permissions()->attach($permission);
    }
});

function employeePayload(int $departmentId, array $overrides = []): array
{
    return array_replace([
        'name' => 'Test Employee',
        'email' => 'employee@example.com',
        'password' => 'SecurePass123!',
        'password_confirmation' => 'SecurePass123!',
        'department_id' => $departmentId,
        'position' => 'Sales Staff',
        'role_slug' => 'user',
        'module_access' => ['sales', 'dashboard'],
    ], $overrides);
}

it('lists all three business roles and marks a missing Admin database role as awaiting activation', function (): void {
    Role::query()->create(['name' => 'PIC Bidang', 'slug' => 'pic']);

    $this->actingAs($this->actor)->get(route('settings.users.create'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('roles.0.slug', 'super_admin')
            ->where('roles.1.slug', 'admin')
            ->where('roles.1.available', false)
            ->where('roles.2.slug', 'user')
            ->where('passwordRules', fn ($rules) => is_string($rules)
                && str_starts_with($rules, 'Password harus terdiri dari minimal ')
                && str_ends_with($rules, ' karakter.')
                && ! str_contains($rules, 'minlength'))
            ->where('modules', fn ($modules) => collect($modules)->contains(fn ($module) => ($module['key'] ?? null) === 'settings'
                    && ($module['label'] ?? null) === 'Pengaturan'
                    && ($module['available'] ?? true) === false
                    && str_contains((string) ($module['description'] ?? ''), 'permission dan policy'))
                && collect($modules)->contains(fn ($module) => ($module['key'] ?? null) === 'ai_manager'
                    && ($module['available'] ?? true) === false
                    && ($module['description'] ?? null) === 'Modul belum tersedia dan tidak dapat diakses.'))
            ->where('roles', fn ($roles) => collect($roles)->pluck('slug')->all() === ['super_admin', 'admin', 'user'])
            ->has('roles', 3));
});

it('creates an unverified account with an individual module allowlist and requires verification and a first-login password change', function (): void {
    Notification::fake();
    Role::query()->create(['name' => 'User', 'slug' => 'user']);

    expect(Position::query()->count())->toBe(0);

    $this->actingAs($this->actor)->post(route('settings.users.store'), employeePayload($this->department->id))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $employee = User::query()->where('email', 'employee@example.com')->firstOrFail();
    expect(Hash::check('SecurePass123!', $employee->password))->toBeTrue()
        ->and($employee->is_active)->toBeTrue()
        ->and($employee->email_verified_at)->toBeNull()
        ->and($employee->must_change_password_at)->not->toBeNull()
        ->and($employee->hasRole('user'))->toBeTrue()
        ->and($employee->position->name)->toBe('Sales Staff')
        ->and(Position::query()->count())->toBe(1)
        ->and($employee->moduleAccessModules())->toBe(['sales', 'dashboard']);
    Notification::assertSentTo($employee, VerifyEmail::class);
});

it('stores a Super Admin department assignment without requiring a Position', function (): void {
    Role::query()->firstOrCreate(['slug' => 'super_admin'], ['name' => 'Super Admin']);

    $purchasing = Department::query()->create([
        'code' => 'PURCHASING',
        'name' => 'Purchasing',
        'is_active' => true,
    ]);

    $this->actingAs($this->actor)->post(route('settings.users.store'), employeePayload($purchasing->id, [
        'name' => 'Purchasing Supervisor',
        'email' => 'purchasing-super-admin@example.com',
        'position' => '',
        'role_slug' => 'super_admin',
        'module_access' => [],
    ]))->assertRedirect()->assertSessionHasNoErrors();

    $employee = User::query()->where('email', 'purchasing-super-admin@example.com')->firstOrFail();
    expect($employee->position_id)->toBeNull()
        ->and($employee->hasRole('super_admin'))->toBeTrue()
        ->and($employee->departmentAccessScopes()->pluck('departments.id')->map(fn ($id): int => (int) $id)->all())->toBe([$purchasing->id])
        ->and($employee->hasDepartmentAccess('PURCHASING'))->toBeTrue();
});

it('allows a newly created unverified account to log in and change its initial password when verification is disabled', function (): void {
    config()->set('fortify.email_verification_enabled', false);
    Notification::fake();
    Role::query()->create(['name' => 'User', 'slug' => 'user']);

    $this->actingAs($this->actor)->post(route('settings.users.store'), employeePayload($this->department->id))
        ->assertRedirect()
        ->assertSessionHas('status', 'Akun dapat digunakan setelah dibuat. Password awal tidak dikirim melalui email dan wajib diganti pada login pertama.');

    $employee = User::query()->where('email', 'employee@example.com')->firstOrFail();
    expect($employee->email_verified_at)->toBeNull()
        ->and($employee->must_change_password_at)->not->toBeNull();
    Notification::assertNothingSent();

    $this->post(route('logout'));
    $this->post(route('login.store'), [
        'email' => $employee->email,
        'password' => 'SecurePass123!',
    ])->assertRedirect(route('account.initial-password.edit', absolute: false));

    $this->get(route('account.initial-password.edit'))->assertOk();
    $this->get(route('dashboard'))->assertRedirect(route('account.initial-password.edit', absolute: false));
    $this->put(route('account.initial-password.update'), [
        'current_password' => 'SecurePass123!',
        'password' => 'AnotherSecure123!',
        'password_confirmation' => 'AnotherSecure123!',
    ])->assertRedirect(route('dashboard', absolute: false));
    $this->get(route('dashboard'))->assertOk();

    expect($employee->fresh()->email_verified_at)->toBeNull()
        ->and($employee->fresh()->must_change_password_at)->toBeNull();
});

it('creates a departmentless Admin with a manual Direksi title and explicit multi-module department scopes', function (): void {
    $adminRole = Role::query()->create(['name' => 'Admin', 'slug' => 'admin']);
    $purchasing = Department::query()->create(['code' => 'PURCHASING', 'name' => 'Purchasing', 'is_active' => true]);

    $this->actingAs($this->actor)->post(route('settings.users.store'), employeePayload($this->department->id, [
        'email' => 'direksi@example.com',
        'department_id' => null,
        'position' => 'Direksi',
        'role_slug' => 'admin',
        'module_access' => ['dashboard', 'sales', 'purchasing'],
        'department_access' => [$this->department->id, $purchasing->id],
    ]))->assertRedirect()->assertSessionHasNoErrors();

    $direksi = User::query()->where('email', 'direksi@example.com')->firstOrFail();
    expect($direksi->position_id)->toBeNull()
        ->and($direksi->position_title)->toBe('Direksi')
        ->and($direksi->departmentAccessIds())->toBe([$this->department->id, $purchasing->id])
        ->and($direksi->hasRole('admin'))->toBeTrue()
        ->and($adminRole->exists)->toBeTrue();
});

it('allows Admin to have no primary Department but rejects a User without a Department', function (): void {
    Role::query()->create(['name' => 'Admin', 'slug' => 'admin']);
    Role::query()->create(['name' => 'User', 'slug' => 'user']);

    $this->actingAs($this->actor)->post(route('settings.users.store'), employeePayload($this->department->id, [
        'email' => 'admin-without-scope@example.com',
        'department_id' => null,
        'position' => 'Direksi',
        'role_slug' => 'admin',
        'module_access' => ['sales'],
        'department_access' => [],
    ]))->assertRedirect()->assertSessionHasNoErrors();

    $admin = User::query()->where('email', 'admin-without-scope@example.com')->firstOrFail();
    expect($admin->position_title)->toBe('Direksi')
        ->and($admin->departmentAccessIds())->toBe([])
        ->and($admin->hasModuleAccess('sales'))->toBeFalse();

    $this->actingAs($this->actor)->post(route('settings.users.store'), employeePayload($this->department->id, [
        'email' => 'user-without-department@example.com',
        'department_id' => null,
        'position' => 'Staff',
        'role_slug' => 'user',
    ]))->assertSessionHasErrors('department_id');
});

it('stores distinct module selections for users assigned to the same role and permits an empty deny-all selection', function (): void {
    Role::query()->create(['name' => 'User', 'slug' => 'user']);
    $this->actingAs($this->actor)->post(route('settings.users.store'), employeePayload($this->department->id, ['module_access' => ['sales']]))->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs($this->actor)->post(route('settings.users.store'), employeePayload($this->department->id, ['email' => 'empty@example.com', 'module_access' => []]))->assertRedirect()->assertSessionHasNoErrors();
    expect(User::query()->where('email', 'employee@example.com')->firstOrFail()->moduleAccessModules())->toBe(['sales'])
        ->and(User::query()->where('email', 'empty@example.com')->firstOrFail()->hasPermission('customers.view'))->toBeFalse();
});

it('rejects legacy multi-role and module-scope fields rather than accepting privilege input', function (): void {
    Role::query()->create(['name' => 'User', 'slug' => 'user']);
    $this->actingAs($this->actor)->post(route('settings.users.store'), employeePayload($this->department->id, [
        'role_ids' => [$this->adminRole->id],
        'module_access' => ['settings'],
    ]))->assertSessionHasErrors(['role_ids', 'module_access.0']);
    $this->assertDatabaseMissing('users', ['email' => 'employee@example.com']);
});

it('rejects legacy role slugs and duplicate employee emails', function (): void {
    Role::query()->create(['name' => 'Sales Staff', 'slug' => 'sales_staff']);
    $this->actingAs($this->actor)->post(route('settings.users.store'), employeePayload($this->department->id, ['role_slug' => 'sales_staff']))
        ->assertSessionHasErrors('role_slug');

    User::factory()->create(['email' => 'employee@example.com']);
    Role::query()->create(['name' => 'User', 'slug' => 'user']);
    $this->actingAs($this->actor)->post(route('settings.users.store'), employeePayload($this->department->id))
        ->assertSessionHasErrors('email');
});

it('allows Super Admin to be created without Department or position while requiring the pair when either is supplied', function (): void {
    $this->actingAs($this->actor)->post(route('settings.users.store'), employeePayload($this->department->id, [
        'email' => 'new-super-admin@example.com',
        'role_slug' => 'super_admin',
        'department_id' => null,
        'position' => null,
    ]))->assertRedirect()->assertSessionHasNoErrors();

    $this->actingAs($this->actor)->post(route('settings.users.store'), employeePayload($this->department->id, [
        'email' => 'incomplete-super-admin@example.com',
        'role_slug' => 'super_admin',
        'department_id' => null,
        'position' => 'Finance Manager',
    ]))->assertSessionHasErrors(['department_id', 'position']);
});

it('records no password in the creation audit and rolls back if auditing fails', function (): void {
    Notification::fake();
    Role::query()->create(['name' => 'User', 'slug' => 'user']);
    $this->actingAs($this->actor)->post(route('settings.users.store'), employeePayload($this->department->id))->assertRedirect();
    $log = AuditLog::query()->where('action', 'user.created')->sole();
    expect($log->new_values)->not->toHaveKey('password');

    $this->mock(AuditLogService::class)->shouldReceive('recordUserAction')->once()->andThrow(new RuntimeException('audit failure'));
    $this->actingAs($this->actor)->post(route('settings.users.store'), employeePayload($this->department->id, ['email' => 'rollback@example.com']))->assertStatus(500);
    $this->assertDatabaseMissing('users', ['email' => 'rollback@example.com']);
});
