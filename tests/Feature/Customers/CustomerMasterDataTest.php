
<?php

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;

beforeEach(function (): void {
    $this->seed(RbacSeeder::class);
});

/**
 * Create an authorized customer administrator.
 */
function createMasterDataAdmin(): User
{
    $user = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
    ]);

    $role = Role::where('slug', 'super_admin')
        ->firstOrFail();

    $user->roles()->attach($role->id);

    return $user;
}

it('prevents changing the original customer creator', function () {
    $admin = createMasterDataAdmin();

    $creator = User::factory()->create([
        'is_active' => true,
    ]);

    $customer = Customer::create([
        'customer_code' => 'CUST-MASTER-001',
        'name' => 'PT Original Customer',
    ]);

    $customer->forceFill([
        'created_by' => $creator->id,
    ])->save();

    $this->actingAs($admin)
        ->patch(route('sales.customers.update', $customer), [
            'name' => 'PT Updated Customer',
            'created_by' => $admin->id,
        ])
        ->assertRedirect(
            route('sales.customers.show', $customer)
        );

    $this->assertDatabaseHas('customers', [
        'id' => $customer->id,
        'name' => 'PT Updated Customer',
        'created_by' => $creator->id,
    ]);

    $audit = AuditLog::where('action', 'customer.updated')
        ->firstOrFail();

    expect(
        array_key_exists('created_by', $audit->new_values)
    )->toBeFalse();
});

it('records only changed customer fields', function () {
    $admin = createMasterDataAdmin();

    $customer = Customer::create([
        'customer_code' => 'CUST-MASTER-002',
        'name' => 'PT Before Update',
        'notes' => 'Existing notes',
    ]);

    $this->actingAs($admin)
        ->patch(route('sales.customers.update', $customer), [
            'name' => 'PT After Update',
            'notes' => 'Existing notes',
        ])
        ->assertRedirect(
            route('sales.customers.show', $customer)
        );

    $audit = AuditLog::where('action', 'customer.updated')
        ->firstOrFail();

    expect($audit->old_values)
        ->toBe(['name' => 'PT Before Update'])
        ->and($audit->new_values)
        ->toBe(['name' => 'PT After Update']);
});

it('allows assigning an active responsible user', function () {
    $admin = createMasterDataAdmin();

    $responsible = User::factory()->create([
        'is_active' => true,
    ]);

    $customer = Customer::create([
        'customer_code' => 'CUST-MASTER-003',
        'name' => 'PT Responsible Customer',
    ]);

    $this->actingAs($admin)
        ->patch(route('sales.customers.update', $customer), [
            'responsible_user_id' => $responsible->id,
        ])
        ->assertRedirect(
            route('sales.customers.show', $customer)
        );

    $this->assertDatabaseHas('customers', [
        'id' => $customer->id,
        'responsible_user_id' => $responsible->id,
    ]);

    $audit = AuditLog::where('action', 'customer.updated')
        ->firstOrFail();

    expect($audit->new_values['responsible_user_id'])
        ->toBe($responsible->id);
});

it('returns 404 when updating a nonexistent customer', function () {
    $admin = createMasterDataAdmin();

    $this->actingAs($admin)
        ->patch('/sales/customers/999999', [
            'name' => 'Invalid Customer',
        ])
        ->assertNotFound();

    $this->assertDatabaseCount('audit_logs', 0);
});
