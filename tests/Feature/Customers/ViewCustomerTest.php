
<?php

use App\Models\Customer;
use App\Models\Department;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->withoutVite();
    $this->seed(RbacSeeder::class);
});

function createCustomerViewAdmin(): User
{
    $admin = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $role = Role::query()
        ->where('slug', 'super_admin')
        ->firstOrFail();

    $admin->roles()->attach($role->id);

    return $admin;
}

test('super admin can view customer list', function () {
    $admin = createCustomerViewAdmin();

    Customer::query()->create([
        'customer_code' => 'CUST-001',
        'name' => 'PT Contoh Abadi',
        'created_by' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->get(route('sales.customers.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('sales/customers/index', false)
            ->has('customers.data', 1)
            ->where('customers.data.0.name', 'PT Contoh Abadi')
            ->where('customers.data.0.canUpdate', true)
            ->has('filters.search')
            ->has('canCreate')
        );
});

test('customer names with 200 unspaced characters remain available on list and detail pages', function () {
    $admin = createCustomerViewAdmin();
    $name = str_repeat('C', 200);
    $longCode = str_repeat('C', 40);
    $customer = Customer::query()->create([
        'customer_code' => $longCode,
        'name' => $name,
        'created_by' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->get(route('sales.customers.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('customers.data.0.name', $name)
            ->where('customers.data.0.customer_code', $longCode));

    $this->get(route('sales.customers.show', $customer))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('customer.name', $name)
            ->where('customer.customer_code', $longCode));
});

test('customer form options expose only active users with minimal fields', function () {
    $admin = createCustomerViewAdmin();
    $admin->forceFill(['name' => 'Zebra Admin'])->save();
    User::factory()->create([
        'name' => 'Alpha Responsible',
        'is_active' => true,
    ]);
    User::factory()->create([
        'name' => 'Beta Inactive',
        'is_active' => false,
    ]);

    $this->actingAs($admin)
        ->get(route('sales.customers.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('sales/customers/index', false)
            ->has('responsibleUsers', 2)
            ->where('responsibleUsers.0.name', 'Alpha Responsible')
            ->where('responsibleUsers.1.name', 'Zebra Admin')
            ->missing('responsibleUsers.0.email')
        );
});

test('super admin can search customers', function () {
    $admin = createCustomerViewAdmin();

    Customer::query()->create([
        'customer_code' => 'CUST-001',
        'name' => 'PT Jakarta Logistik',
        'created_by' => $admin->id,
    ]);

    Customer::query()->create([
        'customer_code' => 'CUST-002',
        'name' => 'PT Bandung Transport',
        'created_by' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->get(route('sales.customers.index', [
            'search' => 'Jakarta',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('sales/customers/index', false)
            ->has('customers.data', 1)
            ->where(
                'customers.data.0.name',
                'PT Jakarta Logistik'
            )
            ->where('filters.search', 'Jakarta')
        );
});

test('super admin can view customer detail', function () {
    $admin = createCustomerViewAdmin();

    $customer = Customer::query()->create([
        'customer_code' => 'CUST-003',
        'name' => 'PT Trustindo Customer',
        'created_by' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->get(route('sales.customers.show', $customer))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('sales/customers/show', false)
            ->where('customer.id', $customer->id)
            ->where('customer.name', 'PT Trustindo Customer')
            ->where('canUpdate', true)
            ->where('openEdit', false)
        );

    $this->actingAs($admin)
        ->get(route('sales.customers.show', $customer).'?action=edit')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('sales/customers/show', false)
            ->where('canUpdate', true)
            ->where('openEdit', true)
        );
});

test('customer list and detail preserve a nullable customer code in Inertia props', function () {
    $admin = createCustomerViewAdmin();
    $customer = Customer::query()->create([
        'customer_code' => null,
        'name' => 'PT Customer Tanpa Kode',
        'created_by' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->get(route('sales.customers.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('sales/customers/index', false)
            ->where('customers.data.0.customer_code', null)
        );

    $this->actingAs($admin)
        ->get(route('sales.customers.show', $customer))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('sales/customers/show', false)
            ->where('customer.customer_code', null)
        );
});

test('customer viewers without update permission do not receive edit options', function () {
    $role = Role::query()->where('slug', 'user')->firstOrFail();
    $viewer = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);
    $viewer->roles()->attach($role->id);
    $department = Department::query()->create([
        'code' => 'SALES',
        'name' => 'Sales & Marketing',
        'is_active' => true,
    ]);
    $position = Position::query()->create([
        'department_id' => $department->id,
        'code' => 'SALES-VIEWER',
        'name' => 'Sales Viewer',
        'is_active' => true,
    ]);
    $viewer->forceFill(['position_id' => $position->id])->save();
    $viewer->configureModuleAccess(['sales']);
    $customer = Customer::query()->create([
        'customer_code' => 'CUST-VIEWER-001',
        'name' => 'PT Viewer Customer',
        'responsible_user_id' => $viewer->id,
    ]);

    $this->actingAs($viewer)
        ->get(route('sales.customers.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('customers.data.0.canUpdate', false)
        );

    $this->actingAs($viewer)
        ->get(route('sales.customers.show', $customer))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('sales/customers/show', false)
            ->where('auth.canViewCustomers', true)
            ->where('canUpdate', false)
            ->where('responsibleUsers', [])
        );
});

test('guest cannot access customer pages', function () {
    $customer = Customer::query()->create([
        'customer_code' => 'CUST-004',
        'name' => 'Guest Test Customer',
    ]);

    $this->get(route('sales.customers.index'))
        ->assertRedirect(route('login'));

    $this->get(route('sales.customers.show', $customer))
        ->assertRedirect(route('login'));
});

test('user without permission cannot view customers', function () {
    $user = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $customer = Customer::query()->create([
        'customer_code' => 'CUST-005',
        'name' => 'Protected Customer',
    ]);

    $this->actingAs($user)
        ->get(route('sales.customers.index'))
        ->assertForbidden();

    $this->actingAs($user)
        ->get(route('sales.customers.show', $customer))
        ->assertForbidden();
});

test('nonexistent customer returns 404', function () {
    $admin = createCustomerViewAdmin();

    $this->actingAs($admin)
        ->get(route('sales.customers.show', 999999))
        ->assertNotFound();
});
