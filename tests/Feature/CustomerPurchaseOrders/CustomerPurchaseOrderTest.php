<?php

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerPurchaseOrder;
use App\Models\Department;
use App\Models\Permission;
use App\Models\Quotation;
use App\Models\Role;
use App\Models\TradingCalculation;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RbacSeeder::class);
});

function customerPoUser(array $permissions): User
{
    $department = Department::query()->firstOrCreate(
        ['code' => 'SALES'],
        ['name' => 'Sales & Marketing', 'is_active' => true]
    );
    $position = $department->positions()->create([
        'name' => 'PO Sales Staff',
        'code' => 'PS-'.substr(uniqid(), -10),
        'is_active' => true,
    ]);
    $user = User::factory()->create(['is_active' => true, 'position_id' => $position->id]);
    $businessRole = Role::query()->where('slug', 'user')->firstOrFail();
    $businessRole->permissions()->detach(Permission::query()->whereIn('slug', [
        'customers.view', 'customer_pos.view', 'customer_pos.create', 'quotations.view', 'quotations.create',
    ])->pluck('id'));
    $user->roles()->attach($businessRole->id);
    $user->configureModuleAccess(['sales']);

    $role = Role::query()->create(['name' => 'PO Test Role', 'slug' => 'po_test_'.uniqid()]);
    $role->permissions()->sync(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
    $user->roles()->attach($role->id);

    return $user;
}

function customerPoPermissions(): array
{
    return ['customer_pos.view', 'customer_pos.create', 'customers.view'];
}

function customerPoQuotationPermissions(): array
{
    return ['quotations.view', 'quotations.create'];
}

function customerPoCustomer(string $name): Customer
{
    return Customer::query()->create(['name' => $name]);
}

function customerPoQuotation(Customer $customer, User $creator, string $amount = '250000.00', string $currency = 'IDR'): Quotation
{
    $source = TradingCalculation::query()->create([
        'calculation_uuid' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'created_by' => $creator->id,
        'transaction_name' => 'Goods',
        'status' => 'draft',
        'currency' => $currency,
        'input_snapshot' => ['transaction_name' => 'Goods'],
        'items_snapshot' => ['items' => []],
        'costs_snapshot' => ['additional_costs' => []],
        'result_snapshot' => ['selling_price' => $amount],
        'total_capital' => $amount,
        'markup_percent' => '25.0000',
        'markup_amount' => '0.00',
        'selling_price' => $amount,
    ]);

    return Quotation::query()->create([
        'quotation_uuid' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'trading_calculation_id' => $source->id,
        'created_by' => $creator->id,
        'status' => 'draft',
        'currency' => $currency,
        'title' => 'Quotation for goods',
        'customer_snapshot' => ['customer_id' => $customer->id, 'name' => $customer->name],
        'source_snapshot' => ['type' => 'trading'],
        'price_snapshot' => ['total_amount' => $amount],
        'total_amount' => $amount,
    ]);
}

function customerPoPayload(Customer $customer, array $quotationIds = [], array $overrides = []): array
{
    return array_replace([
        'customer_id' => $customer->id,
        'external_po_number' => 'PO-CLIENT-001',
        'po_date' => '2026-11-01',
        'received_at' => '2026-11-05 10:30:00+07:00',
        'currency' => 'IDR',
        'order_amount' => '270000.00',
        'quotation_ids' => $quotationIds,
    ], $overrides);
}

it('records independent PO value and exact same-currency quotation difference', function () {
    $actor = customerPoUser(array_merge(customerPoPermissions(), customerPoQuotationPermissions()));
    $customer = customerPoCustomer('PO Customer One');
    $quotation = customerPoQuotation($customer, $actor, '250000.00');

    $this->actingAs($actor)->post(route('sales.customer-pos.store'), customerPoPayload($customer, [$quotation->id]))
        ->assertRedirect();

    $purchaseOrder = CustomerPurchaseOrder::query()->firstOrFail()->load('quotations');
    expect($purchaseOrder->order_amount)->toBe('270000.00')
        ->and($purchaseOrder->status)->toBe('recorded')
        ->and($purchaseOrder->quotations)->toHaveCount(1)
        ->and($purchaseOrder->quotations[0]->pivot->amount_difference)->toBe('20000.00')
        ->and($purchaseOrder->quotations[0]->pivot->quotation_snapshot['status_at_recording'])->toBe('draft')
        ->and($purchaseOrder->quotations[0]->pivot->quotation_snapshot['sent_status_confirmed'])->toBeFalse()
        ->and(AuditLog::query()->where('action', 'customer_po.recorded')->count())->toBe(1);

    $admin = User::factory()->create(['is_active' => true]);
    $admin->roles()->attach(Role::query()->where('slug', 'super_admin')->value('id'));
    $this->actingAs($admin)->get(route('settings.audit-logs.index', ['action' => 'customer_po.recorded']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('logs.data.0.action', 'customer_po.recorded')
            ->where('logs.data.0.new_values.external_po_number', 'PO-CLIENT-001'));
});

it('rejects quotation customer mismatch and does not persist a PO', function () {
    $actor = customerPoUser(array_merge(customerPoPermissions(), customerPoQuotationPermissions()));
    $customer = customerPoCustomer('Expected Customer');
    $otherCustomer = customerPoCustomer('Other Customer');
    $quotation = customerPoQuotation($otherCustomer, $actor);

    $this->actingAs($actor)->post(route('sales.customer-pos.store'), customerPoPayload($customer, [$quotation->id]))
        ->assertSessionHasErrors('quotation_ids');

    expect(CustomerPurchaseOrder::query()->count())->toBe(0);
});

it('denies a quotation link when the actor lacks quotation permission', function () {
    $owner = customerPoUser(array_merge(customerPoPermissions(), customerPoQuotationPermissions()));
    $actor = customerPoUser(customerPoPermissions());
    $customer = customerPoCustomer('Quotation Scope Customer');
    $quotation = customerPoQuotation($customer, $owner);

    $this->actingAs($actor)->post(route('sales.customer-pos.store'), customerPoPayload($customer, [$quotation->id]))
        ->assertForbidden();
});

it('denies a quotation link outside the actor quotation scope', function () {
    $permissions = array_merge(customerPoPermissions(), customerPoQuotationPermissions());
    $owner = customerPoUser($permissions);
    $actor = customerPoUser($permissions);
    $customer = customerPoCustomer('Scoped Quotation Customer');
    $quotation = customerPoQuotation($customer, $owner);

    $this->actingAs($actor)->post(route('sales.customer-pos.store'), customerPoPayload($customer, [$quotation->id]))
        ->assertForbidden();
});

it('allows recording a PO without a quotation and does not assume unique PO numbers', function () {
    $actor = customerPoUser(customerPoPermissions());
    $firstCustomer = customerPoCustomer('PO Customer A');
    $secondCustomer = customerPoCustomer('PO Customer B');

    $this->actingAs($actor)->post(route('sales.customer-pos.store'), customerPoPayload($firstCustomer, []))->assertRedirect();
    $this->actingAs($actor)->post(route('sales.customer-pos.store'), customerPoPayload($secondCustomer, []))->assertRedirect();

    expect(CustomerPurchaseOrder::query()->where('external_po_number', 'PO-CLIENT-001')->count())->toBe(2);
});

it('keeps PO quotation links flexible in both directions without assuming allocation', function () {
    $actor = customerPoUser(array_merge(customerPoPermissions(), customerPoQuotationPermissions()));
    $customer = customerPoCustomer('Flexible Link Customer');
    $firstQuotation = customerPoQuotation($customer, $actor, '100000.00');
    $secondQuotation = customerPoQuotation($customer, $actor, '150000.00');

    $this->actingAs($actor)->post(route('sales.customer-pos.store'), customerPoPayload(
        $customer,
        [$firstQuotation->id, $secondQuotation->id]
    ))->assertRedirect();
    $firstOrder = CustomerPurchaseOrder::query()->firstOrFail()->load('quotations');

    $this->actingAs($actor)->post(route('sales.customer-pos.store'), customerPoPayload(
        $customer,
        [$firstQuotation->id],
        ['external_po_number' => 'PO-CLIENT-002']
    ))->assertRedirect();

    expect($firstOrder->quotations)->toHaveCount(2)
        ->and($firstOrder->quotations[0]->pivot->amount_difference)->toBeNull()
        ->and($firstQuotation->fresh()->customerPurchaseOrders)->toHaveCount(2);
});

it('keeps the customer and linked quotation values frozen in the PO snapshots', function () {
    $actor = customerPoUser(array_merge(customerPoPermissions(), customerPoQuotationPermissions()));
    $customer = customerPoCustomer('Snapshot Customer');
    $quotation = customerPoQuotation($customer, $actor, '250000.00');
    $this->actingAs($actor)->post(route('sales.customer-pos.store'), customerPoPayload($customer, [$quotation->id]));
    $purchaseOrder = CustomerPurchaseOrder::query()->firstOrFail();

    $customer->update(['name' => 'Renamed Customer']);
    $quotation->update(['total_amount' => '999999.00']);
    $purchaseOrder->load('quotations');

    expect($purchaseOrder->customer_snapshot['name'])->toBe('Snapshot Customer')
        ->and($purchaseOrder->quotations[0]->pivot->quotation_snapshot['total_amount'])->toBe('250000.00')
        ->and($purchaseOrder->quotations[0]->pivot->amount_difference)->toBe('20000.00');
});

it('does not calculate a currency difference across different currencies', function () {
    $actor = customerPoUser(array_merge(customerPoPermissions(), customerPoQuotationPermissions()));
    $customer = customerPoCustomer('Currency Customer');
    $quotation = customerPoQuotation($customer, $actor, '250000.00', 'USD');

    $this->actingAs($actor)->post(route('sales.customer-pos.store'), customerPoPayload($customer, [$quotation->id]))->assertRedirect();
    $purchaseOrder = CustomerPurchaseOrder::query()->firstOrFail()->load('quotations');

    expect($purchaseOrder->quotations[0]->pivot->quotation_snapshot['total_amount'])->toBe('250000.00')
        ->and($purchaseOrder->quotations[0]->pivot->quotation_snapshot['currency_matches'])->toBeFalse()
        ->and($purchaseOrder->quotations[0]->pivot->amount_difference)->toBeNull();
});

it('keeps the received PO Sales-scoped and denies users without PO permission', function () {
    $permissions = array_merge(customerPoPermissions(), customerPoQuotationPermissions());
    $owner = customerPoUser($permissions);
    $other = customerPoUser($permissions);
    $customer = customerPoCustomer('PO Access Customer');
    $this->actingAs($owner)->post(route('sales.customer-pos.store'), customerPoPayload($customer, []));
    $purchaseOrder = CustomerPurchaseOrder::query()->firstOrFail();

    $this->actingAs($other)->get(route('sales.customer-pos.show', $purchaseOrder))->assertForbidden();
    $withoutPermission = customerPoUser([]);
    $this->actingAs($withoutPermission)->get(route('sales.customer-pos.index'))->assertForbidden();
});

it('requires the explicit PO permission for Super Admin', function () {
    $admin = User::factory()->create(['is_active' => true]);
    $adminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();
    $admin->roles()->attach($adminRole->id);
    $adminRole->permissions()->detach(Permission::query()->whereIn('slug', ['customer_pos.view', 'customer_pos.create'])->pluck('id'));
    $this->actingAs($admin)->get(route('sales.customer-pos.index'))->assertForbidden();

    $adminRole->permissions()->syncWithoutDetaching(
        Permission::query()->whereIn('slug', ['customer_pos.view', 'customer_pos.create'])->pluck('id')
    );
    $customer = customerPoCustomer('Admin PO Customer');
    $this->actingAs($admin)->post(route('sales.customer-pos.store'), customerPoPayload($customer, []))->assertRedirect();
    $this->actingAs($admin)->get(route('sales.customer-pos.index'))->assertOk();
});

it('supports PO search, pagination, and detail', function () {
    $actor = customerPoUser(customerPoPermissions());
    $customer = customerPoCustomer('Searchable PO Buyer');
    $this->actingAs($actor)->post(route('sales.customer-pos.store'), customerPoPayload($customer, []));
    $purchaseOrder = CustomerPurchaseOrder::query()->firstOrFail();

    $this->actingAs($actor)->get(route('sales.customer-pos.index', ['search' => 'Searchable']))
        ->assertOk()->assertInertia(fn ($page) => $page->has('purchaseOrders.data', 1));
    $this->actingAs($actor)->get(route('sales.customer-pos.show', $purchaseOrder))
        ->assertOk()->assertInertia(fn ($page) => $page->where('purchaseOrder.status', 'recorded')
        ->where('purchaseOrder.external_po_number', 'PO-CLIENT-001'));
});

it('returns the correct search-preserving pages when results span multiple pages', function () {
    $actor = customerPoUser(customerPoPermissions());
    $customer = customerPoCustomer('Multi-page PO Customer');

    foreach (range(1, 16) as $number) {
        CustomerPurchaseOrder::query()->create([
            'customer_id' => $customer->id,
            'external_po_number' => sprintf('PAGE-PO-%02d', $number),
            'po_date' => '2026-11-01',
            'received_at' => '2026-11-05 10:30:00+07:00',
            'currency' => 'IDR',
            'order_amount' => '270000.00',
            'status' => 'recorded',
            'received_by' => $actor->id,
            'customer_snapshot' => ['customer_id' => $customer->id, 'name' => $customer->name],
            'po_snapshot' => ['external_po_number' => sprintf('PAGE-PO-%02d', $number)],
        ]);
    }

    $this->actingAs($actor)->get(route('sales.customer-pos.index', [
        'search' => 'PAGE-PO',
        'page' => 2,
    ]))->assertOk()->assertInertia(fn ($page) => $page
        ->where('purchaseOrders.current_page', 2)
        ->where('purchaseOrders.last_page', 2)
        ->where('purchaseOrders.total', 16)
        ->where('filters.search', 'PAGE-PO')
        ->has('purchaseOrders.data', 1));

    $this->actingAs($actor)->get(route('sales.customer-pos.index', [
        'search' => 'PAGE-PO',
        'page' => 3,
    ]))->assertOk()->assertInertia(fn ($page) => $page
        ->where('purchaseOrders.current_page', 3)
        ->where('purchaseOrders.last_page', 2)
        ->where('filters.search', 'PAGE-PO')
        ->has('purchaseOrders.data', 0));
});
