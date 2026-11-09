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
    bool $isPic = false,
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
        'name' => $isPic ? 'PIC' : 'Staff',
        'is_active' => $positionActive,
    ]);
    $role = Role::query()->create([
        'name' => 'Customer Role '.fake()->unique()->numerify('####'),
        'slug' => 'customer-role-'.fake()->unique()->numerify('####'),
    ]);
    $permissions = Permission::query()
        ->whereIn('slug', $permissionSlugs)
        ->pluck('id');
    $role->permissions()->attach($permissions);

    if ($isPic) {
        $picRole = Role::query()->firstOrCreate(
            ['slug' => 'pic'],
            ['name' => 'PIC', 'is_system' => false]
        );
        $roleIds = [$role->id, $picRole->id];
    } else {
        $roleIds = [$role->id];
    }

    $user = User::factory()->create([
        'is_active' => $userActive,
        'email_verified_at' => now(),
    ]);
    $user->forceFill(['position_id' => $position->id])->save();
    $user->roles()->attach($roleIds);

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

test('non sales pic with view permission sees only assigned customers', function () {
    $pic = createScopedCustomerUser('OPS', ['customers.view'], isPic: true);
    $assigned = createScopedCustomer('Customer PIC Sendiri', $pic);
    createScopedCustomer('Customer PIC Lain');

    $this->actingAs($pic)
        ->get(route('sales.customers.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('customers.total', 1)
            ->where('customers.data.0.id', $assigned->id)
        );
});

test('non sales pic cannot view another customer by changing the URL id', function () {
    $pic = createScopedCustomerUser('OPS', ['customers.view'], isPic: true);
    $otherCustomer = createScopedCustomer('Customer PIC Lain');

    $this->actingAs($pic)
        ->get(route('sales.customers.show', $otherCustomer))
        ->assertForbidden();
});

test('non sales pic cannot update a customer even when assigned', function () {
    $pic = createScopedCustomerUser(
        'OPS',
        ['customers.view', 'customers.update'],
        isPic: true
    );
    $customer = createScopedCustomer('Customer Milik PIC', $pic);

    $this->actingAs($pic)
        ->patch(route('sales.customers.update', $customer), [
            'name' => 'Nama Tidak Boleh Berubah',
        ])
        ->assertForbidden();

    expect($customer->refresh()->name)->toBe('Customer Milik PIC');
});

test('non sales staff with customer permission but without pic role is denied', function () {
    $staff = createScopedCustomerUser('OPS', ['customers.view']);
    $customer = createScopedCustomer('Customer Tidak Ditugaskan');

    $this->actingAs($staff)
        ->get(route('sales.customers.index'))
        ->assertForbidden();

    $this->actingAs($staff)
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

test('inactive position or department fails closed for non sales pic access', function () {
    $inactivePositionPic = createScopedCustomerUser(
        'OPS',
        ['customers.view'],
        isPic: true,
        positionActive: false
    );
    $inactiveDepartmentPic = createScopedCustomerUser(
        'HRGA',
        ['customers.view'],
        isPic: true,
        departmentActive: false
    );

    $this->actingAs($inactivePositionPic)
        ->get(route('sales.customers.index'))
        ->assertForbidden();

    $this->actingAs($inactiveDepartmentPic)
        ->get(route('sales.customers.index'))
        ->assertForbidden();
});

test('create and update permissions are checked independently for sales users', function () {
    $createOnly = createScopedCustomerUser('SALES', ['customers.create']);
    $updateOnly = createScopedCustomerUser('SALES', ['customers.update']);
    $customer = createScopedCustomer('Customer Existing');

    $this->actingAs($createOnly)
        ->post(route('sales.customers.store'), ['name' => 'Customer Baru'])
        ->assertRedirect();

    $this->actingAs($createOnly)
        ->patch(route('sales.customers.update', $customer), ['name' => 'Tidak Update'])
        ->assertForbidden();

    $this->actingAs($updateOnly)
        ->post(route('sales.customers.store'), ['name' => 'Tidak Create'])
        ->assertForbidden();

    $this->actingAs($updateOnly)
        ->patch(route('sales.customers.update', $customer), ['name' => 'Customer Updated'])
        ->assertRedirect();
});

test('search and pagination remain inside the non sales pic assignment scope', function () {
    $pic = createScopedCustomerUser('OPS', ['customers.view'], isPic: true);

    foreach (range(1, 11) as $index) {
        createScopedCustomer('Customer PIC '.$index, $pic);
    }

    createScopedCustomer('Unique Foreign Customer');

    $this->actingAs($pic)
        ->get(route('sales.customers.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('customers.total', 11)
            ->has('customers.data', 10)
        );

    $this->actingAs($pic)
        ->get(route('sales.customers.index', ['search' => 'Unique Foreign']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('customers.total', 0)
            ->has('customers.data', 0)
        );
});

test('changing customer assignment immediately changes the authorized pic', function () {
    $admin = createScopedSuperAdmin();
    $oldPic = createScopedCustomerUser('OPS', ['customers.view'], isPic: true);
    $newPic = createScopedCustomerUser('HRGA', ['customers.view'], isPic: true);
    $customer = createScopedCustomer('Customer Assignment', $oldPic);

    $this->actingAs($oldPic)
        ->get(route('sales.customers.show', $customer))
        ->assertOk();

    $this->actingAs($admin)
        ->patch(route('sales.customers.update', $customer), [
            'responsible_user_id' => $newPic->id,
        ])
        ->assertRedirect();

    $this->actingAs($oldPic)
        ->get(route('sales.customers.show', $customer))
        ->assertForbidden();

    $this->actingAs($newPic)
        ->get(route('sales.customers.show', $customer))
        ->assertOk();
});

test('multi role non sales pic permission does not create global customer access', function () {
    $pic = createScopedCustomerUser('OPS', ['customers.view'], isPic: true);
    $extraRole = Role::query()->create([
        'name' => 'Additional Customer Viewer',
        'slug' => 'additional-customer-viewer',
    ]);
    $extraRole->permissions()->attach(
        Permission::query()->where('slug', 'customers.view')->value('id')
    );
    $pic->roles()->attach($extraRole->id);

    $assigned = createScopedCustomer('Assigned Multi Role', $pic);
    $unassigned = createScopedCustomer('Unassigned Multi Role');

    $this->actingAs($pic)
        ->get(route('sales.customers.show', $assigned))
        ->assertOk();

    $this->actingAs($pic)
        ->get(route('sales.customers.show', $unassigned))
        ->assertForbidden();
});
