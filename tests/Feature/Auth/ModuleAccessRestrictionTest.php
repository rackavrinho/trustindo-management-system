<?php

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Permission;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function moduleAccessUser(array $permissions, bool $configured = false, array $modules = []): User
{
    $role = Role::query()->create([
        'name' => 'Module Access Test Role',
        'slug' => 'module_access_test_role',
    ]);

    $permissionIds = collect($permissions)->map(fn (string $slug) => Permission::query()->firstOrCreate(
        ['slug' => $slug],
        ['name' => $slug, 'module' => explode('.', $slug)[0]],
    )->getKey());
    $role->permissions()->sync($permissionIds);

    $user = User::factory()->create(['module_access_configured' => $configured]);
    $user->roles()->attach($role->getKey());

    if ($configured) {
        $user->configureModuleAccess($modules);
    }

    return $user;
}

function moduleAccessAdmin(array $permissions): User
{
    $role = Role::query()->create([
        'name' => 'Super Admin',
        'slug' => 'super_admin',
        'is_system' => true,
    ]);
    $role->permissions()->sync(collect($permissions)->map(fn (string $slug) => Permission::query()->firstOrCreate(
        ['slug' => $slug],
        ['name' => $slug, 'module' => 'users'],
    )->getKey()));

    $user = User::factory()->create(['is_active' => true]);
    $user->roles()->attach($role->getKey());

    return $user;
}

function moduleAccessDepartmentAndPosition(string $code, string $name): array
{
    $department = Department::query()->create(['code' => $code, 'name' => $name]);
    $position = Position::query()->create([
        'department_id' => $department->getKey(),
        'code' => "{$code}-STAFF",
        'name' => "{$name} Staff",
    ]);

    return [$department, $position];
}

it('preserves role-based access for legacy users without module configuration', function (): void {
    $user = moduleAccessUser(['customers.view', 'vendor_invoices.view']);

    expect($user->hasPermission('customers.view'))->toBeTrue()
        ->and($user->hasPermission('vendor_invoices.view'))->toBeTrue()
        ->and($user->module_access_configured)->toBeFalse();
});

it('restricts role permissions to selected modules without granting role permissions', function (): void {
    $user = moduleAccessUser([
        'customers.view',
        'suppliers.view',
        'vendor_invoices.view',
        'settings.view',
    ], true, ['sales']);

    expect($user->hasPermission('customers.view'))->toBeTrue()
        ->and($user->hasPermission('suppliers.view'))->toBeFalse()
        ->and($user->hasPermission('vendor_invoices.view'))->toBeFalse()
        ->and($user->hasPermission('settings.view'))->toBeTrue()
        ->and($user->hasPermission('customers.create'))->toBeFalse();
});

it('denies every controlled module for a configured empty allowlist', function (): void {
    $user = moduleAccessUser([
        'customers.view',
        'suppliers.view',
        'vendor_invoices.view',
    ], true, []);

    expect($user->hasPermission('customers.view'))->toBeFalse()
        ->and($user->hasPermission('suppliers.view'))->toBeFalse()
        ->and($user->hasPermission('vendor_invoices.view'))->toBeFalse();
});

it('enforces the supported module keys with a PostgreSQL check constraint', function (): void {
    $user = User::factory()->create();

    expect(fn () => DB::table('user_module_access')->insert([
        'user_id' => $user->getKey(),
        'module' => 'settings',
    ]))->toThrow(QueryException::class);
});

it('blocks direct URL access after the module restriction even when the role grants permission', function (): void {
    $department = Department::query()->create(['code' => 'SALES', 'name' => 'Sales']);
    $position = Position::query()->create([
        'department_id' => $department->getKey(),
        'code' => 'SALES-STAFF',
        'name' => 'Sales Staff',
    ]);
    $user = moduleAccessUser(['customers.view'], true, ['accounting']);
    $user->forceFill(['email_verified_at' => now(), 'is_active' => true])->save();
    $user->forceFill(['position_id' => $position->getKey()])->save();

    $this->actingAs($user)
        ->get(route('sales.customers.index'))
        ->assertForbidden();
});

it('shares effective module permissions with Inertia navigation after module restrictions', function (): void {
    [$department, $position] = moduleAccessDepartmentAndPosition('SALES', 'Sales');
    $user = moduleAccessUser([
        'customers.view',
        'suppliers.view',
        'vendor_invoices.view',
    ], true, ['sales']);
    $user->forceFill([
        'email_verified_at' => now(),
        'is_active' => true,
        'position_id' => $position->getKey(),
    ])->save();

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.canViewCustomers', true)
            ->where('auth.canViewSuppliers', false)
            ->where('auth.canViewVendorInvoices', false)
        );
});

it('records before and after module restrictions when a legacy user is configured', function (): void {
    $adminRole = Role::query()->create([
        'name' => 'Super Admin',
        'slug' => 'super_admin',
        'is_system' => true,
    ]);
    $adminRole->permissions()->sync(collect(['users.update', 'roles.assign'])->map(fn (string $slug) => Permission::query()->firstOrCreate(
        ['slug' => $slug],
        ['name' => $slug, 'module' => 'users'],
    )->getKey()));
    $admin = User::factory()->create(['is_active' => true]);
    $admin->roles()->attach($adminRole->getKey());

    $staffRole = Role::query()->create(['name' => 'Sales', 'slug' => 'sales']);
    $staffRole->permissions()->attach(Permission::query()->firstOrCreate(
        ['slug' => 'customers.view'],
        ['name' => 'View Customers', 'module' => 'customers'],
    )->getKey());
    $department = Department::query()->create(['code' => 'SALES', 'name' => 'Sales']);
    $position = Position::query()->create([
        'department_id' => $department->getKey(),
        'code' => 'SALES-STAFF',
        'name' => 'Sales Staff',
    ]);
    $employee = User::factory()->create([
        'position_id' => $position->getKey(),
        'is_active' => true,
    ]);
    $employee->roles()->attach($staffRole->getKey());

    $this->actingAs($admin)
        ->put(route('settings.users.update', $employee), [
            'name' => $employee->name,
            'email' => $employee->email,
            'department_id' => $department->getKey(),
            'position_id' => $position->getKey(),
            'role_ids' => [$staffRole->getKey()],
            'module_access_action' => 'configure',
            'module_access' => [],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($employee->fresh()->module_access_configured)->toBeTrue()
        ->and($employee->fresh()->hasPermission('customers.view'))->toBeFalse();

    $audit = AuditLog::query()->where('action', 'user.updated')->sole();
    expect($audit->old_values)->toMatchArray([
        'module_access_configured' => false,
        'module_access' => null,
    ])->and($audit->new_values)->toMatchArray([
        'module_access_configured' => true,
        'module_access' => [],
    ]);
});

it('keeps legacy users following roles when profile and role fields change without a module operation', function (): void {
    Notification::fake();
    $admin = moduleAccessAdmin(['users.update', 'roles.assign']);
    [$department, $salesPosition] = moduleAccessDepartmentAndPosition('SALES', 'Sales');
    [$otherDepartment, $otherPosition] = moduleAccessDepartmentAndPosition('OPS', 'Operations');

    $salesRole = Role::query()->create(['name' => 'Sales Staff', 'slug' => 'sales_staff']);
    $salesRole->permissions()->attach(Permission::query()->firstOrCreate(
        ['slug' => 'customers.view'],
        ['name' => 'View Customers', 'module' => 'customers'],
    )->getKey());
    $purchasingRole = Role::query()->create(['name' => 'Purchasing Staff', 'slug' => 'purchasing_staff']);
    $purchasingRole->permissions()->attach(Permission::query()->firstOrCreate(
        ['slug' => 'suppliers.view'],
        ['name' => 'View Suppliers', 'module' => 'suppliers'],
    )->getKey());
    $employee = User::factory()->create([
        'position_id' => $salesPosition->getKey(),
        'is_active' => true,
    ]);
    $employee->roles()->attach($salesRole->getKey());

    $this->actingAs($admin)
        ->put(route('settings.users.update', $employee), [
            'name' => 'Legacy User Updated',
            'email' => 'legacy-updated@example.com',
            'department_id' => $otherDepartment->getKey(),
            'position_id' => $otherPosition->getKey(),
            'role_ids' => [$salesRole->getKey()],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($employee->fresh()->module_access_configured)->toBeFalse()
        ->and($employee->fresh()->hasPermission('customers.view'))->toBeTrue();

    $this->actingAs($admin)
        ->put(route('settings.users.update', $employee), [
            'name' => 'Legacy User Updated',
            'email' => 'legacy-updated@example.com',
            'department_id' => $otherDepartment->getKey(),
            'position_id' => $otherPosition->getKey(),
            'role_ids' => [$purchasingRole->getKey()],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($employee->fresh()->module_access_configured)->toBeFalse()
        ->and($employee->fresh()->hasPermission('suppliers.view'))->toBeTrue()
        ->and(AuditLog::query()->where('action', 'user.updated')->count())->toBe(2);
});

it('requires an explicit matching operation when setting module restrictions', function (): void {
    $admin = moduleAccessAdmin(['users.update', 'roles.assign']);
    [$department, $position] = moduleAccessDepartmentAndPosition('SALES', 'Sales');
    $role = Role::query()->create(['name' => 'Sales Staff', 'slug' => 'sales_staff']);
    $legacy = User::factory()->create(['position_id' => $position->getKey(), 'is_active' => true]);
    $legacy->roles()->attach($role->getKey());
    $configured = moduleAccessUser(['customers.view'], true, ['sales']);
    $configured->forceFill(['position_id' => $position->getKey(), 'is_active' => true])->save();
    $roleId = $configured->roles()->value('roles.id');

    $this->actingAs($admin)
        ->put(route('settings.users.update', $legacy), [
            'name' => $legacy->name,
            'email' => $legacy->email,
            'department_id' => $department->getKey(),
            'position_id' => $position->getKey(),
            'role_ids' => [$role->getKey()],
            'module_access' => [],
        ])
        ->assertSessionHasErrors('module_access_action');

    $this->put(route('settings.users.update', $legacy), [
        'name' => $legacy->name,
        'email' => $legacy->email,
        'department_id' => $department->getKey(),
        'position_id' => $position->getKey(),
        'role_ids' => [$role->getKey()],
        'module_access_action' => 'update',
        'module_access' => [],
    ])->assertSessionHasErrors('module_access_action');

    $this->put(route('settings.users.update', $configured), [
        'name' => $configured->name,
        'email' => $configured->email,
        'department_id' => $department->getKey(),
        'position_id' => $position->getKey(),
        'role_ids' => [$roleId],
        'module_access_action' => 'configure',
        'module_access' => [],
    ])->assertSessionHasErrors('module_access_action');

    expect($legacy->fresh()->module_access_configured)->toBeFalse()
        ->and($configured->fresh()->moduleAccessModules())->toBe(['sales']);
});

it('updates configured module selections only through an explicit update operation', function (): void {
    $admin = moduleAccessAdmin(['users.update', 'roles.assign']);
    [$department, $position] = moduleAccessDepartmentAndPosition('SALES', 'Sales');
    $role = Role::query()->create(['name' => 'Cross Module Staff', 'slug' => 'cross_module_staff']);
    $role->permissions()->sync([
        Permission::query()->firstOrCreate(
            ['slug' => 'customers.view'],
            ['name' => 'View Customers', 'module' => 'customers'],
        )->getKey(),
        Permission::query()->firstOrCreate(
            ['slug' => 'suppliers.view'],
            ['name' => 'View Suppliers', 'module' => 'suppliers'],
        )->getKey(),
    ]);
    $employee = User::factory()->create([
        'position_id' => $position->getKey(),
        'is_active' => true,
        'module_access_configured' => true,
    ]);
    $employee->roles()->attach($role->getKey());
    $employee->configureModuleAccess(['sales']);

    $this->actingAs($admin)
        ->put(route('settings.users.update', $employee), [
            'name' => $employee->name,
            'email' => $employee->email,
            'department_id' => $department->getKey(),
            'position_id' => $position->getKey(),
            'role_ids' => [$role->getKey()],
            'module_access_action' => 'update',
            'module_access' => ['purchasing'],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($employee->fresh()->moduleAccessModules())->toBe(['purchasing'])
        ->and($employee->fresh()->hasPermission('customers.view'))->toBeFalse()
        ->and($employee->fresh()->hasPermission('suppliers.view'))->toBeTrue();

    $audit = AuditLog::query()->where('action', 'user.updated')->sole();
    expect($audit->old_values)->toMatchArray(['module_access' => ['sales']])
        ->and($audit->new_values)->toMatchArray(['module_access' => ['purchasing']]);
});

it('shows stored module choices and marks legacy access when editing a user', function (): void {
    $adminRole = Role::query()->create([
        'name' => 'Super Admin',
        'slug' => 'super_admin',
        'is_system' => true,
    ]);
    $adminPermissions = collect(['users.view', 'users.update', 'roles.assign'])->map(fn (string $slug) => Permission::query()->firstOrCreate(
        ['slug' => $slug],
        ['name' => $slug, 'module' => 'users'],
    )->getKey());
    $adminRole->permissions()->sync($adminPermissions);
    $admin = User::factory()->create(['is_active' => true]);
    $admin->roles()->attach($adminRole->getKey());

    $department = Department::query()->create(['code' => 'SALES', 'name' => 'Sales']);
    $position = Position::query()->create([
        'department_id' => $department->getKey(),
        'code' => 'SALES-STAFF',
        'name' => 'Sales Staff',
    ]);
    $employee = moduleAccessUser(['customers.view', 'suppliers.view']);
    $employee->forceFill(['position_id' => $position->getKey()])->save();

    $this->actingAs($admin)
        ->get(route('settings.users.show', $employee))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/users/show', false)
            ->where('employee.module_access_configured', false)
            ->where('employee.module_access', ['sales', 'purchasing'])
            ->where('moduleAccessModules.0.key', 'sales')
            ->where('moduleAccessModules.1.key', 'purchasing')
            ->where('moduleAccessModules.2.key', 'accounting')
            ->where('moduleAccessModules.3.available', false)
        );
});

it('summarizes role grants, configured modules, and effective modules without overstating access', function (): void {
    $admin = moduleAccessAdmin(['users.view']);
    $role = Role::query()->create(['name' => 'Sales Purchasing', 'slug' => 'sales_purchasing']);
    $role->permissions()->sync([
        Permission::query()->firstOrCreate(
            ['slug' => 'customers.view'],
            ['name' => 'View Customers', 'module' => 'customers'],
        )->getKey(),
        Permission::query()->firstOrCreate(
            ['slug' => 'suppliers.view'],
            ['name' => 'View Suppliers', 'module' => 'suppliers'],
        )->getKey(),
    ]);
    $department = Department::query()->create(['code' => 'SALES', 'name' => 'Sales']);
    $position = Position::query()->create([
        'department_id' => $department->getKey(),
        'code' => 'SALES-STAFF',
        'name' => 'Sales Staff',
    ]);
    $employee = User::factory()->create([
        'position_id' => $position->getKey(),
        'is_active' => true,
        'module_access_configured' => true,
    ]);
    $employee->roles()->attach($role->getKey());
    $employee->configureModuleAccess(['sales']);

    $this->actingAs($admin)
        ->get(route('settings.users.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/users/index', false)
            ->where('users.data.0.access.configured', true)
            ->where('users.data.0.access.role_permission_modules', ['Sales & Marketing', 'Purchasing'])
            ->where('users.data.0.access.configured_modules', ['Sales & Marketing'])
            ->where('users.data.0.access.effective_modules', ['Sales & Marketing'])
        );
});

it('summarizes unconfigured users as following their roles', function (): void {
    $admin = moduleAccessAdmin(['users.view']);
    $role = Role::query()->create(['name' => 'Sales Staff', 'slug' => 'sales_staff']);
    $role->permissions()->attach(Permission::query()->firstOrCreate(
        ['slug' => 'customers.view'],
        ['name' => 'View Customers', 'module' => 'customers'],
    )->getKey());
    $employee = User::factory()->create(['is_active' => true]);
    $employee->roles()->attach($role->getKey());

    $this->actingAs($admin)
        ->get(route('settings.users.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/users/index', false)
            ->where('users.data.0.access.configured', false)
            ->where('users.data.0.access.role_permission_modules', ['Sales & Marketing'])
            ->where('users.data.0.access.configured_modules', [])
            ->where('users.data.0.access.effective_modules', ['Sales & Marketing'])
        );
});
