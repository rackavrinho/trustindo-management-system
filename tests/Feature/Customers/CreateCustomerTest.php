
<?php

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;

beforeEach(function () {
    $this->seed(RbacSeeder::class);
});

function createAuthorizedCustomerTestUser(): User
{
    $user = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $role = Role::where('slug', 'super_admin')->firstOrFail();
    $user->roles()->attach($role->id);

    return $user;
}

it('allows super admin to create a customer through HTTP', function () {
    $admin = createAuthorizedCustomerTestUser();
    $responsible = User::factory()->create(['is_active' => true]);

    $response = $this->actingAs($admin)->post(
        route('sales.customers.store'),
        [
            'customer_code' => 'CUST-HTTP-001',
            'name' => 'PT Customer HTTP Test',
            'responsible_user_id' => $responsible->id,
            'notes' => 'Customer pengujian',
            'created_by' => $responsible->id,
        ]
    );

    $customer = Customer::query()
        ->where('customer_code', 'CUST-HTTP-001')
        ->firstOrFail();

    $response->assertRedirect(route('sales.customers.show', $customer));
    $response->assertSessionHas('status');

    $this->assertDatabaseHas('customers', [
        'customer_code' => 'CUST-HTTP-001',
        'name' => 'PT Customer HTTP Test',
        'responsible_user_id' => $responsible->id,
        'created_by' => $admin->id,
    ]);
});

it('records an audit log after customer creation', function () {
    $admin = createAuthorizedCustomerTestUser();

    $response = $this->actingAs($admin)->post(route('sales.customers.store'), [
        'name' => 'Customer Audit HTTP',
    ]);

    $customer = Customer::where('name', 'Customer Audit HTTP')
        ->firstOrFail();

    $response->assertRedirect(route('sales.customers.show', $customer));

    $audit = AuditLog::where('action', 'customer.created')
        ->firstOrFail();

    expect($audit->actor_id)->toBe($admin->id)
        ->and($audit->subject_type)->toBe($customer->getMorphClass())
        ->and($audit->subject_id)->toBe($customer->id)
        ->and($audit->new_values['name'])->toBe($customer->name);
});

it('rejects unauthenticated customer creation', function () {
    $this->post(route('sales.customers.store'), [
        'name' => 'Guest Customer',
    ])->assertRedirect(route('login'));

    $this->assertDatabaseCount('customers', 0);
});

it('rejects users without customer creation permission', function () {
    $user = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($user)->post(route('sales.customers.store'), [
        'name' => 'Unauthorized Customer',
    ])->assertForbidden();

    $this->assertDatabaseCount('customers', 0);
    $this->assertDatabaseHas('audit_logs', [
        'actor_id' => $user->id,
        'action' => 'authorization.denied',
    ]);
});

it('rejects invalid customer data', function () {
    $admin = createAuthorizedCustomerTestUser();

    $this->actingAs($admin)
        ->from(route('dashboard'))
        ->post(route('sales.customers.store'), [
            'name' => '',
            'customer_code' => str_repeat('A', 41),
        ])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasErrors(['name', 'customer_code']);

    $this->assertDatabaseCount('customers', 0);
});

it('rejects duplicate customer codes', function () {
    $admin = createAuthorizedCustomerTestUser();

    Customer::create([
        'customer_code' => 'CUST-DUP-001',
        'name' => 'Existing Customer',
    ]);

    $this->actingAs($admin)
        ->from(route('dashboard'))
        ->post(route('sales.customers.store'), [
            'customer_code' => 'CUST-DUP-001',
            'name' => 'Duplicate Customer',
        ])
        ->assertSessionHasErrors(['customer_code']);

    $this->assertDatabaseCount('customers', 1);
});
