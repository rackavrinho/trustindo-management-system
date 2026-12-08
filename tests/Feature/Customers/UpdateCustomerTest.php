
<?php

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\CustomerService;
use Database\Seeders\RbacSeeder;

beforeEach(function (): void {
    $this->withoutVite();
    $this->seed(RbacSeeder::class);
});

function createAuthorizedCustomerUpdateUser(): User
{
    $user = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $role = Role::query()
        ->where('slug', 'super_admin')
        ->firstOrFail();

    $user->roles()->attach($role->id);

    return $user;
}

it('allows super admin to update customer data', function () {
    $admin = createAuthorizedCustomerUpdateUser();

    $customer = Customer::create([
        'customer_code' => 'CUST-UPD-001',
        'name' => 'PT Customer Lama',
    ]);

    $customer->forceFill([
        'created_by' => $admin->id,
    ])->save();

    $this->actingAs($admin)
        ->patch(route('sales.customers.update', $customer), [
            'customer_code' => 'CUST-UPD-002',
            'name' => 'PT Customer Baru',
            'notes' => 'Data diperbarui',
        ])
        ->assertRedirect(route('sales.customers.show', $customer))
        ->assertSessionHas('status');

    $this->assertDatabaseHas('customers', [
        'id' => $customer->id,
        'customer_code' => 'CUST-UPD-002',
        'name' => 'PT Customer Baru',
        'notes' => 'Data diperbarui',
        'created_by' => $admin->id,
    ]);
});

it('allows partial customer updates', function () {
    $admin = createAuthorizedCustomerUpdateUser();

    $customer = Customer::create([
        'customer_code' => 'CUST-PARTIAL-001',
        'name' => 'PT Partial Customer',
        'notes' => 'Catatan lama',
    ]);

    $this->actingAs($admin)
        ->patch(route('sales.customers.update', $customer), [
            'notes' => 'Catatan baru',
        ])
        ->assertRedirect(route('sales.customers.show', $customer));

    $this->assertDatabaseHas('customers', [
        'id' => $customer->id,
        'customer_code' => 'CUST-PARTIAL-001',
        'name' => 'PT Partial Customer',
        'notes' => 'Catatan baru',
    ]);
});

it('records customer changes in audit log', function () {
    $admin = createAuthorizedCustomerUpdateUser();

    $customer = Customer::create([
        'customer_code' => 'CUST-AUDIT-001',
        'name' => 'PT Audit Lama',
        'notes' => 'Catatan awal',
    ]);

    $this->actingAs($admin)
        ->patch(route('sales.customers.update', $customer), [
            'name' => 'PT Audit Baru',
            'notes' => 'Catatan akhir',
        ])
        ->assertRedirect(route('sales.customers.show', $customer));

    $audit = AuditLog::where('action', 'customer.updated')
        ->firstOrFail();

    expect($audit->actor_id)->toBe($admin->id)
        ->and($audit->subject_type)->toBe($customer->getMorphClass())
        ->and($audit->subject_id)->toBe($customer->id)
        ->and($audit->old_values['name'])->toBe('PT Audit Lama')
        ->and($audit->new_values['name'])->toBe('PT Audit Baru')
        ->and($audit->old_values['notes'])->toBe('Catatan awal')
        ->and($audit->new_values['notes'])->toBe('Catatan akhir');
});

it('rejects unauthenticated customer updates', function () {
    $customer = Customer::create([
        'name' => 'PT Protected Customer',
    ]);

    $this->patch(route('sales.customers.update', $customer), [
        'name' => 'Unauthorized Update',
    ])->assertRedirect(route('login'));

    $this->assertDatabaseHas('customers', [
        'id' => $customer->id,
        'name' => 'PT Protected Customer',
    ]);
});

it('rejects users without update permission', function () {
    $user = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $customer = Customer::create([
        'name' => 'PT Restricted Customer',
    ]);

    $this->actingAs($user)
        ->patch(route('sales.customers.update', $customer), [
            'name' => 'Unauthorized Update',
        ])
        ->assertForbidden();

    $this->assertDatabaseHas('customers', [
        'id' => $customer->id,
        'name' => 'PT Restricted Customer',
    ]);

    $this->assertDatabaseHas('audit_logs', [
        'actor_id' => $user->id,
        'action' => 'authorization.denied',
    ]);
});

it('rejects duplicate customer codes', function () {
    $admin = createAuthorizedCustomerUpdateUser();

    Customer::create([
        'customer_code' => 'CUST-DUP-001',
        'name' => 'PT Customer Pertama',
    ]);

    $customer = Customer::create([
        'customer_code' => 'CUST-DUP-002',
        'name' => 'PT Customer Kedua',
    ]);

    $this->actingAs($admin)
        ->from(route('sales.customers.show', $customer))
        ->patch(route('sales.customers.update', $customer), [
            'customer_code' => 'CUST-DUP-001',
        ])
        ->assertSessionHasErrors(['customer_code']);

    $this->assertDatabaseHas('customers', [
        'id' => $customer->id,
        'customer_code' => 'CUST-DUP-002',
    ]);
});

it('allows retaining the existing customer code', function () {
    $admin = createAuthorizedCustomerUpdateUser();

    $customer = Customer::create([
        'customer_code' => 'CUST-SAME-001',
        'name' => 'PT Customer Lama',
    ]);

    $this->actingAs($admin)
        ->patch(route('sales.customers.update', $customer), [
            'customer_code' => 'CUST-SAME-001',
            'name' => 'PT Customer Baru',
        ])
        ->assertRedirect(route('sales.customers.show', $customer));

    $this->assertDatabaseHas('customers', [
        'id' => $customer->id,
        'customer_code' => 'CUST-SAME-001',
        'name' => 'PT Customer Baru',
    ]);
});

it('rejects invalid customer update data', function () {
    $admin = createAuthorizedCustomerUpdateUser();

    $inactiveUser = User::factory()->create([
        'is_active' => false,
    ]);

    $customer = Customer::create([
        'name' => 'PT Valid Customer',
    ]);

    $this->actingAs($admin)
        ->from(route('sales.customers.show', $customer))
        ->patch(route('sales.customers.update', $customer), [
            'name' => '',
            'customer_code' => str_repeat('A', 41),
            'responsible_user_id' => $inactiveUser->id,
        ])
        ->assertSessionHasErrors([
            'name',
            'customer_code',
            'responsible_user_id',
        ]);

    $this->assertDatabaseHas('customers', [
        'id' => $customer->id,
        'name' => 'PT Valid Customer',
    ]);
});

it('does not create an audit log when nothing changes', function () {
    $admin = createAuthorizedCustomerUpdateUser();

    $customer = Customer::create([
        'customer_code' => 'CUST-NOCHANGE-001',
        'name' => 'PT Unchanged Customer',
    ]);

    $this->actingAs($admin)
        ->patch(route('sales.customers.update', $customer), [
            'name' => 'PT Unchanged Customer',
        ])
        ->assertRedirect(route('sales.customers.show', $customer));

    $this->assertDatabaseCount('audit_logs', 0);
});

it('rolls back customer changes when audit logging fails', function () {
    $admin = createAuthorizedCustomerUpdateUser();

    $customer = Customer::create([
        'customer_code' => 'CUST-ROLLBACK-001',
        'name' => 'PT Original Customer',
    ]);

    $auditService = Mockery::mock(AuditLogService::class);

    $auditService->shouldReceive('recordCustomerUpdated')
        ->once()
        ->andThrow(new RuntimeException('Simulated audit failure'));

    $this->app->instance(AuditLogService::class, $auditService);

    expect(fn () => app(CustomerService::class)->update(
        $customer,
        ['name' => 'PT Failed Update'],
        $admin
    ))->toThrow(RuntimeException::class);

    $this->assertDatabaseHas('customers', [
        'id' => $customer->id,
        'name' => 'PT Original Customer',
    ]);

    $this->assertDatabaseCount('audit_logs', 0);
});
