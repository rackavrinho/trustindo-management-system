<?php

use App\Models\Department;
use App\Models\Permission;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use App\Services\MedicalRecordAuthorization;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
        'dashboard.view_department',
        'suppliers.view',
        'vendor_invoices.view',
        'settings.view',
    ], true, ['sales', 'dashboard']);

    expect($user->hasPermission('customers.view'))->toBeTrue()
        ->and($user->hasPermission('suppliers.view'))->toBeFalse()
        ->and($user->hasPermission('vendor_invoices.view'))->toBeFalse()
        ->and($user->hasPermission('settings.view'))->toBeTrue()
        ->and($user->hasPermission('customers.create'))->toBeFalse();
});

it('denies every controlled module for a configured empty allowlist', function (): void {
    $user = moduleAccessUser([
        'customers.view',
        'dashboard.view_department',
        'suppliers.view',
        'vendor_invoices.view',
    ], true, []);

    expect($user->hasPermission('customers.view'))->toBeFalse()
        ->and($user->hasPermission('suppliers.view'))->toBeFalse()
        ->and($user->hasPermission('vendor_invoices.view'))->toBeFalse();
});

it('keeps separate Admin module allowlists unchanged when shared role permissions change', function (): void {
    $role = Role::query()->create(['name' => 'Admin', 'slug' => 'admin']);
    $customerPermission = Permission::query()->firstOrCreate(['slug' => 'customers.view'], ['name' => 'View Customers', 'module' => 'customers']);
    $supplierPermission = Permission::query()->firstOrCreate(['slug' => 'suppliers.view'], ['name' => 'View Suppliers', 'module' => 'suppliers']);
    $role->permissions()->sync([$customerPermission->getKey()]);

    $salesAdmin = User::factory()->create(['is_active' => true, 'module_access_configured' => true]);
    $salesAdmin->roles()->attach($role);
    $salesAdmin->configureModuleAccess(['sales']);
    $salesDepartment = Department::query()->create(['code' => 'SALES', 'name' => 'Sales', 'is_active' => true]);
    $salesAdmin->departmentAccessScopes()->sync([$salesDepartment->id]);
    $purchasingAdmin = User::factory()->create(['is_active' => true, 'module_access_configured' => true]);
    $purchasingAdmin->roles()->attach($role);
    $purchasingAdmin->configureModuleAccess(['purchasing']);
    $purchasingDepartment = Department::query()->create(['code' => 'PURCHASING', 'name' => 'Purchasing', 'is_active' => true]);
    $purchasingAdmin->departmentAccessScopes()->sync([$purchasingDepartment->id]);

    $role->permissions()->sync([$customerPermission->getKey(), $supplierPermission->getKey()]);

    expect($salesAdmin->fresh()->moduleAccessModules())->toBe(['sales'])
        ->and($salesAdmin->fresh()->departmentAccessIds())->toBe([$salesDepartment->id])
        ->and($salesAdmin->fresh()->hasDepartmentAccess('SALES'))->toBeTrue()
        ->and($salesAdmin->fresh()->hasPermission('customers.view'))->toBeTrue()
        ->and($salesAdmin->fresh()->hasPermission('suppliers.view'))->toBeFalse()
        ->and($purchasingAdmin->fresh()->moduleAccessModules())->toBe(['purchasing'])
        ->and($purchasingAdmin->fresh()->hasPermission('customers.view'))->toBeFalse()
        ->and($purchasingAdmin->fresh()->hasPermission('suppliers.view'))->toBeTrue();
});

it('requires each Admin module to have an explicit matching Department scope', function (): void {
    $sales = Department::query()->create(['code' => 'SALES', 'name' => 'Sales', 'is_active' => true]);
    $purchasing = Department::query()->firstOrCreate(['code' => 'PURCHASING'], ['name' => 'Purchasing', 'is_active' => true]);
    $accounting = Department::query()->create(['code' => 'ACC', 'name' => 'Accounting', 'is_active' => true]);
    $role = Role::query()->create(['name' => 'Admin', 'slug' => 'admin']);
    $permissions = collect(['customers.view', 'suppliers.view', 'vendor_invoices.view', 'dashboard.view_department'])
        ->map(fn (string $slug) => Permission::query()->firstOrCreate(['slug' => $slug], ['name' => $slug, 'module' => 'test'])->getKey());
    $role->permissions()->sync($permissions);

    $admin = User::factory()->create(['is_active' => true, 'module_access_configured' => true]);
    $admin->roles()->attach($role);
    $admin->configureModuleAccess(['dashboard', 'sales', 'purchasing', 'accounting']);
    $admin->departmentAccessScopes()->sync([$sales->id, $purchasing->id]);

    expect($admin->hasPermission('customers.view'))->toBeTrue()
        ->and($admin->hasPermission('suppliers.view'))->toBeTrue()
        ->and($admin->hasPermission('vendor_invoices.view'))->toBeFalse()
        ->and($admin->hasDepartmentAccess($sales->id))->toBeTrue()
        ->and($admin->hasDepartmentAccess($accounting->id))->toBeFalse()
        ->and($admin->hasModuleAccess('sales'))->toBeTrue()
        ->and($admin->hasModuleAccess('purchasing'))->toBeTrue()
        ->and($admin->hasModuleAccess('accounting'))->toBeFalse();

    $admin->departmentAccessScopes()->sync([]);
    expect($admin->fresh()->hasPermission('customers.view'))->toBeFalse()
        ->and($admin->fresh()->hasModuleAccess('dashboard'))->toBeTrue();
});

it('allows explicit Admin Medical access only with HR and Department scope', function (): void {
    $department = Department::query()->create(['code' => 'HRGA', 'name' => 'HR & GA', 'is_active' => true]);
    $role = Role::query()->create(['name' => 'Admin', 'slug' => 'admin']);
    $permissions = collect(['hr_ga.access', 'medical_records.view'])->map(fn (string $slug) => Permission::query()->create([
        'name' => $slug,
        'slug' => $slug,
        'module' => 'hr_ga',
    ]));
    $role->permissions()->sync($permissions->pluck('id'));
    $admin = User::factory()->create(['is_active' => true, 'module_access_configured' => true]);
    $admin->roles()->attach($role);
    $admin->configureModuleAccess(['hr_ga']);
    $admin->departmentAccessScopes()->sync([$department->id]);

    expect($admin->hasPermission('medical_records.view'))->toBeTrue()
        ->and(app(MedicalRecordAuthorization::class)->can($admin, 'view'))->toBeTrue();

    $admin->departmentAccessScopes()->sync([]);
    expect($admin->fresh()->hasPermission('medical_records.view'))->toBeFalse()
        ->and(app(MedicalRecordAuthorization::class)->can($admin->fresh(), 'view'))->toBeFalse();
});

it('denies Admin access to User Management even if that role has user permissions', function (): void {
    $department = Department::query()->create(['code' => 'SALES', 'name' => 'Sales', 'is_active' => true]);
    $role = Role::query()->create(['name' => 'Admin', 'slug' => 'admin']);
    $role->permissions()->sync(collect(['users.view', 'users.create', 'roles.assign'])->map(fn (string $slug) => Permission::query()->firstOrCreate(
        ['slug' => $slug], ['name' => $slug, 'module' => 'users'],
    )->getKey()));
    $admin = User::factory()->create(['is_active' => true, 'module_access_configured' => true]);
    $admin->roles()->attach($role);
    $admin->configureModuleAccess(['sales']);
    $admin->departmentAccessScopes()->sync([$department->id]);

    $this->actingAs($admin)->get(route('settings.users.index'))->assertForbidden();
});

it('requires both an individual module allowlist and an explicit Department scope on Admin routes', function (): void {
    $sales = Department::query()->create(['code' => 'SALES', 'name' => 'Sales', 'is_active' => true]);
    $purchasing = Department::query()->create(['code' => 'PURCHASING', 'name' => 'Purchasing', 'is_active' => true]);
    $role = Role::query()->create(['name' => 'Admin', 'slug' => 'admin']);
    $role->permissions()->sync(collect(['customers.view', 'suppliers.view'])->map(fn (string $slug) => Permission::query()->firstOrCreate(
        ['slug' => $slug], ['name' => $slug, 'module' => 'test'],
    )->getKey()));
    $admin = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'module_access_configured' => true]);
    $admin->roles()->attach($role);
    $admin->configureModuleAccess(['sales', 'purchasing']);

    $this->actingAs($admin)->get(route('sales.customers.index'))->assertForbidden();

    $admin->departmentAccessScopes()->sync([$sales->id]);
    $this->get(route('sales.customers.index'))->assertOk();
    $this->get(route('purchasing.suppliers.index'))->assertForbidden();

    expect($admin->fresh()->hasDepartmentAccess($purchasing->id))->toBeFalse()
        ->and($admin->fresh()->hasModuleAccess('purchasing'))->toBeFalse();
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
        'dashboard.view_department',
        'suppliers.view',
        'vendor_invoices.view',
    ], true, ['sales', 'dashboard']);
    $user->forceFill([
        'email_verified_at' => now(),
        'is_active' => true,
        'position_id' => $position->getKey(),
    ])->save();
    $businessRole = Role::query()->firstOrCreate(
        ['slug' => 'user'],
        ['name' => 'User'],
    );
    $user->roles()->attach($businessRole->getKey());

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.canViewCustomers', true)
            ->where('auth.canViewSuppliers', false)
            ->where('auth.canViewVendorInvoices', false)
        );
});

it('preserves legacy module configuration when updating a user profile', function (): void {
    $admin = moduleAccessAdmin(['users.view', 'users.update', 'roles.assign']);
    [$department, $position] = moduleAccessDepartmentAndPosition('SALES', 'Sales');
    $role = Role::query()->create(['name' => 'Sales Staff', 'slug' => 'sales_staff']);
    $employee = moduleAccessUser(['customers.view'], false);
    $employee->forceFill(['position_id' => $position->getKey(), 'is_active' => true])->save();
    $employee->roles()->attach($role->getKey());

    $this->actingAs($admin)->put(route('settings.users.update', $employee), [
        'name' => 'Updated Legacy User', 'email' => $employee->email,
        'department_id' => $department->getKey(), 'position' => 'Sales Staff',
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($employee->fresh()->module_access_configured)->toBeFalse()
        ->and($employee->fresh()->hasPermission('customers.view'))->toBeTrue();
});

it('preserves Department scope and individual module allowlist when a user changes business roles', function (): void {
    $admin = moduleAccessAdmin(['users.view', 'users.update', 'roles.assign']);
    [$department, $position] = moduleAccessDepartmentAndPosition('SALES', 'Sales');
    $businessAdmin = Role::query()->create(['name' => 'Admin', 'slug' => 'admin']);
    Role::query()->create(['name' => 'User', 'slug' => 'user']);
    $employee = User::factory()->create(['position_id' => $position->getKey(), 'is_active' => true]);
    $employee->roles()->attach($businessAdmin->getKey());
    $employee->configureModuleAccess(['sales', 'dashboard']);

    $this->actingAs($admin)->put(route('settings.users.update', $employee), [
        'name' => $employee->name, 'email' => $employee->email,
        'department_id' => $department->getKey(), 'position' => 'Sales Staff', 'role_slug' => 'user', 'module_access' => ['sales', 'dashboard'],
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($employee->fresh()->hasRole('user'))->toBeTrue()
        ->and($employee->fresh()->moduleAccessModules())->toBe(['sales', 'dashboard']);
});

it('audits module access controls and returns them in the user edit form', function (): void {
    $admin = moduleAccessAdmin(['users.view', 'users.update', 'roles.assign']);
    [$department, $position] = moduleAccessDepartmentAndPosition('SALES', 'Sales');
    $employee = moduleAccessUser(['customers.view'], true, ['sales']);
    $employee->roles()->sync([Role::query()->create(['name' => 'Admin', 'slug' => 'admin'])->getKey()]);
    $employee->forceFill(['position_id' => $position->getKey(), 'is_active' => true])->save();
    $purchasing = Department::query()->firstOrCreate(['code' => 'PURCHASING'], ['name' => 'Purchasing', 'is_active' => true]);

    $this->actingAs($admin)->put(route('settings.users.update', $employee), [
        'name' => $employee->name, 'email' => $employee->email,
        'department_id' => $department->getKey(), 'position' => 'Sales Staff',
        'module_access' => ['purchasing'],
        'department_access' => [$purchasing->getKey()],
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($employee->fresh()->moduleAccessModules())->toBe(['purchasing']);

    $this->actingAs($admin)->get(route('settings.users.show', $employee))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('employee.module_access', ['purchasing'])->has('modules'));
});

it('shows existing module allowlist in the user form without changing it on read', function (): void {
    $adminRole = Role::query()->create(['name' => 'Super Admin', 'slug' => 'super_admin', 'is_system' => true]);
    $adminRole->permissions()->sync(collect(['users.view', 'roles.assign'])->map(fn (string $slug) => Permission::query()->firstOrCreate(
        ['slug' => $slug], ['name' => $slug, 'module' => 'users'],
    )->getKey()));
    $admin = User::factory()->create(['is_active' => true]);
    $admin->roles()->attach($adminRole->getKey());
    [$department, $position] = moduleAccessDepartmentAndPosition('SALES', 'Sales');
    $employee = moduleAccessUser(['customers.view', 'suppliers.view']);
    $employee->forceFill(['position_id' => $position->getKey()])->save();

    $this->actingAs($admin)->get(route('settings.users.show', $employee))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('settings/users/show', false)
        ->where('employee.module_access_configured', false)
        ->where('employee.module_access', [])
        ->missing('moduleAccessModules'));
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
