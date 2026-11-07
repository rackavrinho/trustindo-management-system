
<?php

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\CustomerService;
use Database\Seeders\RbacSeeder;
use Illuminate\Auth\Access\AuthorizationException;

beforeEach(function () {
    $this->seed(RbacSeeder::class);
});

function createCustomerTestAdmin(): User
{
    $admin = User::factory()->create(['is_active' => true]);

    $role = Role::where('slug', 'super_admin')->firstOrFail();

    $admin->roles()->attach($role->id);

    return $admin;
}

it('allows super admin to create a customer', function () {
    $admin = createCustomerTestAdmin();
    $otherUser = User::factory()->create(['is_active' => true]);

    $customer = app(CustomerService::class)->create([
        'customer_code' => 'CUST-001',
        'name' => 'PT Customer Test',
        'responsible_user_id' => $otherUser->id,
        'created_by' => $otherUser->id,
        'notes' => 'Customer untuk pengujian',
    ], $admin);

    expect($customer)->toBeInstanceOf(Customer::class)
        ->and($customer->exists)->toBeTrue()
        ->and($customer->created_by)->toBe($admin->id);

    $this->assertDatabaseHas('customers', [
        'id' => $customer->id,
        'customer_code' => 'CUST-001',
        'name' => 'PT Customer Test',
        'responsible_user_id' => $otherUser->id,
        'created_by' => $admin->id,
    ]);
});

it('records a customer creation audit log', function () {
    $admin = createCustomerTestAdmin();

    $customer = app(CustomerService::class)->create([
        'name' => 'Customer Audit Test',
        'notes' => 'Catatan tidak untuk audit',
    ], $admin);

    $audit = AuditLog::where('action', 'customer.created')
        ->firstOrFail();

    expect($audit->actor_id)->toBe($admin->id)
        ->and($audit->subject_type)->toBe($customer->getMorphClass())
        ->and($audit->subject_id)->toBe($customer->id)
        ->and($audit->new_values['name'])->toBe('Customer Audit Test')
        ->and($audit->new_values)->not->toHaveKey('notes');

    $this->assertDatabaseCount('audit_logs', 1);
});

it('rejects a user without customer creation permission', function () {
    $user = User::factory()->create(['is_active' => true]);

    expect(fn () => app(CustomerService::class)->create([
        'name' => 'Unauthorized Customer',
    ], $user))->toThrow(AuthorizationException::class);

    $this->assertDatabaseCount('customers', 0);
    $this->assertDatabaseCount('audit_logs', 0);
});

it('rolls back customer creation when audit logging fails', function () {
    $admin = createCustomerTestAdmin();

    $auditService = Mockery::mock(AuditLogService::class);

    $auditService->shouldReceive('recordCustomerCreated')
        ->once()
        ->andThrow(new RuntimeException('Simulated audit failure'));

    $customerService = new CustomerService($auditService);

    expect(fn () => $customerService->create([
        'name' => 'Rollback Customer',
    ], $admin))->toThrow(RuntimeException::class);

    $this->assertDatabaseCount('customers', 0);
    $this->assertDatabaseCount('audit_logs', 0);
});
