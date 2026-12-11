<?php

use App\Models\Customer;
use App\Models\Department;
use App\Models\Permission;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->withoutVite();
    $this->seed(RbacSeeder::class);
});

function createScopedCustomerUser(
    string $departmentCode,
    array $permissionSlugs,
    string $businessRole = 'user',
    bool $positionActive = true,
    bool $departmentActive = true,
    bool $userActive = true
): User {
    $department = Department::query()->firstOrCreate(
        ['code' => $departmentCode],
        ['name' => $departmentCode.' Department', 'is_active' => $departmentActive]
    );

    if (! $departmentActive && $department->is_active) {
        $department->forceFill(['is_active' => false])->save();
    }
    $position = Position::query()->create([
        'department_id' => $department->id,
        'code' => $departmentCode.'-'.fake()->unique()->numerify('####'),
        'name' => 'Staff',
        'is_active' => $positionActive,
    ]);
    $role = Role::query()->where('slug', $businessRole)->firstOrFail();
    $permissions = Permission::query()
        ->whereIn('slug', $permissionSlugs)
        ->pluck('id');
    $role->permissions()->syncWithoutDetaching($permissions);

    $user = User::factory()->create([
        'is_active' => $userActive,
        'email_verified_at' => now(),
    ]);
    $user->forceFill(['position_id' => $position->id])->save();
    $user->roles()->attach($role->id);
    $user->configureModuleAccess(['sales']);

    if ($businessRole === 'admin') {
        $user->departmentAccessScopes()->sync([$department->id]);
    }

    return $user;
}

function createLegacyPicViewer(string $departmentCode = 'OPS'): User
{
    $department = Department::query()->create([
        'code' => $departmentCode,
        'name' => $departmentCode.' Department',
        'is_active' => true,
    ]);
    $position = Position::query()->create([
        'department_id' => $department->id,
        'code' => $departmentCode.'-LEGACY-PIC',
        'name' => 'Legacy PIC',
        'is_active' => true,
    ]);
    $viewerRole = Role::query()->create([
        'name' => 'Legacy Customer Viewer',
        'slug' => 'legacy-customer-viewer',
    ]);
    $viewerRole->permissions()->attach(Permission::query()->where('slug', 'customers.view')->value('id'));
    $picRole = Role::query()->create(['name' => 'Legacy PIC', 'slug' => 'pic']);
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $user->forceFill(['position_id' => $position->id])->save();
    $user->roles()->attach([$viewerRole->id, $picRole->id]);
    $user->configureModuleAccess(['sales']);

    return $user;
}

function createScopedCustomer(string $name, ?User $responsible = null): Customer
{
    return Customer::query()->create([
        'name' => $name,
        'responsible_user_id' => $responsible?->id,
    ]);
}

function createScopedSuperAdmin(array $withoutPermissions = []): User
{
    $user = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);
    $role = Role::query()->where('slug', 'super_admin')->firstOrFail();

    if ($withoutPermissions !== []) {
        $permissionIds = Permission::query()
            ->whereIn('slug', $withoutPermissions)
            ->pluck('id');
        $role->permissions()->detach($permissionIds);
    }

    $user->roles()->attach($role->id);

    return $user;
}

test('super admin with view permission can view all customers globally', function () {
    $admin = createScopedSuperAdmin();
    $customer = createScopedCustomer('Customer Global');

    $this->actingAs($admin)
        ->get(route('sales.customers.show', $customer))
        ->assertOk();

    $this->actingAs($admin)
        ->get(route('sales.customers.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('customers.total', 1)
        );
});

test('super admin without view permission is denied customer access', function () {
    $admin = createScopedSuperAdmin(['customers.view']);
    $customer = createScopedCustomer('Customer Terlindungi');

    $this->actingAs($admin)
        ->get(route('sales.customers.index'))
        ->assertForbidden();

    $this->actingAs($admin)
        ->get(route('sales.customers.show', $customer))
        ->assertForbidden();
});

test('super admin create and update actions require their own permissions', function () {
    $admin = createScopedSuperAdmin(['customers.create', 'customers.update']);
    $customer = createScopedCustomer('Customer Protected From Super Admin');

    $this->actingAs($admin)
        ->post(route('sales.customers.store'), ['name' => 'Customer Baru'])
        ->assertForbidden();

    $this->actingAs($admin)
        ->patch(route('sales.customers.update', $customer), ['name' => 'Tidak Berubah'])
        ->assertForbidden();

    expect($customer->refresh()->name)->toBe('Customer Protected From Super Admin');
});

test('active sales user with view permission can view customers across assignments', function () {
    $salesUser = createScopedCustomerUser('SALES', ['customers.view']);
    $customer = createScopedCustomer('Customer Tim Sales');

    $this->actingAs($salesUser)
        ->get(route('sales.customers.show', $customer))
        ->assertOk();
});

test('active sales Admin with view permission and Department Scope can view customers globally', function () {
    $salesAdmin = createScopedCustomerUser('SALES', ['customers.view'], businessRole: 'admin');
    $customer = createScopedCustomer('Customer Sales Admin');

    $this->actingAs($salesAdmin)
        ->get(route('sales.customers.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('customers.total', 1)
        );
});

test('non sales User cannot view an assigned customer by changing the URL id', function () {
    $user = createScopedCustomerUser('OPS', ['customers.view']);
    $assigned = createScopedCustomer('Customer Assigned Outside Sales', $user);

    $this->actingAs($user)
        ->get(route('sales.customers.show', $assigned))
        ->assertForbidden();
});

test('non sales User cannot update a customer even when responsible', function () {
    $user = createScopedCustomerUser('OPS', ['customers.view', 'customers.update']);
    $customer = createScopedCustomer('Customer Assigned Outside Sales', $user);

    $this->actingAs($user)
        ->patch(route('sales.customers.update', $customer), [
            'name' => 'Nama Tidak Boleh Berubah',
        ])
        ->assertForbidden();

    expect($customer->refresh()->name)->toBe('Customer Assigned Outside Sales');
});

test('legacy pic role and customer permission do not bypass business role Department Scope', function () {
    $legacyPic = createLegacyPicViewer();
    $customer = createScopedCustomer('Customer Legacy PIC Assigned', $legacyPic);

    $this->actingAs($legacyPic)
        ->get(route('sales.customers.index'))
        ->assertForbidden();

    $this->actingAs($legacyPic)
        ->get(route('sales.customers.show', $customer))
        ->assertForbidden();
});

test('inactive user is denied even with super admin role and permission', function () {
    $admin = User::factory()->create([
        'is_active' => false,
        'email_verified_at' => now(),
    ]);
    $role = Role::query()->where('slug', 'super_admin')->firstOrFail();
    $admin->roles()->attach($role->id);

    $this->actingAs($admin)
        ->get(route('sales.customers.index'))
        ->assertRedirect(route('login'));
});

test('inactive position or department fails closed for sales access', function () {
    $inactivePositionUser = createScopedCustomerUser(
        'SALES',
        ['customers.view'],
        positionActive: false
    );
    $inactiveDepartmentUser = createScopedCustomerUser(
        'SALES',
        ['customers.view'],
        departmentActive: false
    );

    $this->actingAs($inactivePositionUser)
        ->get(route('sales.customers.index'))
        ->assertForbidden();

    $this->actingAs($inactiveDepartmentUser)
        ->get(route('sales.customers.index'))
        ->assertForbidden();
});

test('inactive non sales position or department fails closed for Customer access', function () {
    $inactivePositionUser = createScopedCustomerUser('OPS', ['customers.view'], positionActive: false);
    $inactiveDepartmentUser = createScopedCustomerUser('HRGA', ['customers.view'], departmentActive: false);

    $this->actingAs($inactivePositionUser)
        ->get(route('sales.customers.index'))
        ->assertForbidden();

    $this->actingAs($inactiveDepartmentUser)
        ->get(route('sales.customers.index'))
        ->assertForbidden();
});

test('create and update permissions are checked independently for sales users', function () {
    $userRole = Role::query()->where('slug', 'user')->firstOrFail();
    $customerWritePermissionIds = Permission::query()
        ->whereIn('slug', ['customers.create', 'customers.update'])
        ->pluck('id');
    $userRole->permissions()->detach($customerWritePermissionIds);

    $createOnly = createScopedCustomerUser('SALES', ['customers.create']);
    $customer = createScopedCustomer('Customer Existing');

    $this->actingAs($createOnly)
        ->post(route('sales.customers.store'), ['name' => 'Customer Baru'])
        ->assertRedirect();

    $this->actingAs($createOnly)
        ->patch(route('sales.customers.update', $customer), ['name' => 'Tidak Update'])
        ->assertForbidden();

    $userRole->permissions()->detach(Permission::query()->where('slug', 'customers.create')->pluck('id'));
    $updateOnly = createScopedCustomerUser('SALES', ['customers.update']);

    $this->actingAs($updateOnly)
        ->post(route('sales.customers.store'), ['name' => 'Tidak Create'])
        ->assertForbidden();

    $this->actingAs($updateOnly)
        ->patch(route('sales.customers.update', $customer), ['name' => 'Customer Updated'])
        ->assertRedirect();
});

test('sales User search and pagination retain the Department-scoped Customer list', function () {
    $salesUser = createScopedCustomerUser('SALES', ['customers.view']);

    foreach (range(1, 11) as $index) {
        createScopedCustomer('Customer Sales '.$index, $salesUser);
    }

    createScopedCustomer('Unique Foreign Customer');

    $this->actingAs($salesUser)
        ->get(route('sales.customers.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('customers.total', 12)
            ->has('customers.data', 10)
        );

    $this->actingAs($salesUser)
        ->get(route('sales.customers.index', ['search' => 'Unique Foreign']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('customers.total', 1)
            ->has('customers.data', 1)
        );
});

test('changing customer assignment preserves the data but does not grant non sales access', function () {
    $admin = createScopedSuperAdmin();
    $oldResponsible = createScopedCustomerUser('OPS', ['customers.view']);
    $newResponsible = createScopedCustomerUser('HRGA', ['customers.view']);
    $customer = createScopedCustomer('Customer Assignment', $oldResponsible);

    $this->actingAs($oldResponsible)
        ->get(route('sales.customers.show', $customer))
        ->assertForbidden();

    $this->actingAs($admin)
        ->patch(route('sales.customers.update', $customer), [
            'responsible_user_id' => $newResponsible->id,
        ])
        ->assertRedirect();

    expect($customer->refresh()->responsible_user_id)->toBe($newResponsible->id);

    $this->actingAs($oldResponsible)
        ->get(route('sales.customers.show', $customer))
        ->assertForbidden();

    $this->actingAs($newResponsible)
        ->get(route('sales.customers.show', $customer))
        ->assertForbidden();
});

test('multi role legacy viewer does not create non sales Customer access', function () {
    $legacyViewer = createLegacyPicViewer();
    $extraRole = Role::query()->create([
        'name' => 'Additional Customer Viewer',
        'slug' => 'additional-customer-viewer',
    ]);
    $extraRole->permissions()->attach(
        Permission::query()->where('slug', 'customers.view')->value('id')
    );
    $legacyViewer->roles()->attach($extraRole->id);

    $assigned = createScopedCustomer('Assigned Multi Role', $legacyViewer);
    $unassigned = createScopedCustomer('Unassigned Multi Role');

    $this->actingAs($legacyViewer)
        ->get(route('sales.customers.show', $assigned))
        ->assertForbidden();

    $this->actingAs($legacyViewer)
        ->get(route('sales.customers.show', $unassigned))
        ->assertForbidden();
});
