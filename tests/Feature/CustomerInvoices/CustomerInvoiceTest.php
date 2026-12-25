<?php

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\CustomerPurchaseOrder;
use App\Models\DeliveryNote;
use App\Models\Department;
use App\Models\FleetUnit;
use App\Models\OperationalReconciliation;
use App\Models\OperationalSchedule;
use App\Models\Permission;
use App\Models\Quotation;
use App\Models\Role;
use App\Models\TradingCalculation;
use App\Models\User;
use App\Services\OperationalReconciliationAuthorization;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RbacSeeder::class);
});

function invoiceActor(array $permissions, string $department = 'SALES'): User
{
    $dept = Department::query()->firstOrCreate(['code' => $department], ['name' => $department, 'is_active' => true]);
    $position = $dept->positions()->create(['name' => 'Invoice staff', 'code' => 'INV-'.Str::random(8), 'is_active' => true]);
    $user = User::factory()->create(['is_active' => true, 'position_id' => $position->id]);
    $role = Role::query()->create(['name' => 'Invoice test role', 'slug' => 'inv_'.Str::lower(Str::random(12))]);
    $role->permissions()->sync(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
    $user->roles()->attach($role->id);

    return $user;
}

function invoiceCustomer(string $name): Customer
{
    return Customer::query()->create(['name' => $name]);
}

function invoicePo(Customer $customer, User $receiver, string $amount = '1234.56', string $currency = 'IDR', bool $withDeliveryEvidence = true): CustomerPurchaseOrder
{
    $po = CustomerPurchaseOrder::query()->create([
        'customer_id' => $customer->id,
        'external_po_number' => 'EXT-'.Str::upper(Str::random(8)),
        'po_date' => '2026-10-20',
        'received_at' => '2026-10-21 10:00:00+07:00',
        'currency' => $currency,
        'order_amount' => $amount,
        'status' => 'recorded',
        'received_by' => $receiver->id,
        'customer_snapshot' => ['customer_id' => $customer->id, 'name' => $customer->name],
        'po_snapshot' => ['external_po_number' => 'source'],
    ]);

    if ($withDeliveryEvidence) {
        $calculation = TradingCalculation::query()->create([
            'calculation_uuid' => (string) Str::uuid(), 'customer_id' => $customer->id, 'created_by' => $receiver->id,
            'transaction_name' => 'Invoice Trading Source', 'status' => 'draft', 'currency' => $currency,
            'input_snapshot' => [], 'items_snapshot' => ['items' => []], 'costs_snapshot' => ['additional_costs' => []],
            'result_snapshot' => ['selling_price' => $amount], 'total_capital' => '1000.00', 'markup_percent' => '20.0000',
            'markup_amount' => '200.00', 'selling_price' => $amount,
        ]);
        $quotation = Quotation::query()->create([
            'quotation_uuid' => (string) Str::uuid(), 'customer_id' => $customer->id, 'trading_calculation_id' => $calculation->id,
            'created_by' => $receiver->id, 'status' => 'released', 'currency' => $currency, 'title' => 'Invoice Trading Source',
            'customer_snapshot' => ['name' => $customer->name], 'source_snapshot' => ['type' => 'trading'],
            'price_snapshot' => ['currency' => $currency, 'total' => $amount], 'total_amount' => $amount,
        ]);
        $po->quotations()->attach($quotation->id, ['quotation_snapshot' => ['quotation_uuid' => $quotation->quotation_uuid]]);
        DeliveryNote::query()->create([
            'delivery_uuid' => (string) Str::uuid(), 'customer_purchase_order_id' => $po->id, 'customer_id' => $customer->id,
            'delivery_date' => '2026-11-09', 'origin_address' => 'Origin', 'destination_address' => 'Destination',
            'status' => 'recorded', 'created_by' => $receiver->id, 'customer_snapshot' => ['name' => $customer->name],
            'po_snapshot' => ['external_po_number' => $po->external_po_number], 'delivery_snapshot' => ['status' => 'recorded'],
        ]);
    }

    return $po;
}

it('preserves the operational reconciliation invoice reference for Sales scoped Admins', function (): void {
    $sales = Department::query()->firstOrCreate(['code' => 'SALES'], ['name' => 'Sales & Marketing', 'is_active' => true]);
    $adminRole = Role::query()->where('slug', 'admin')->firstOrFail();
    $admin = User::factory()->create(['is_active' => true]);
    $admin->roles()->attach($adminRole);
    $admin->configureModuleAccess(['sales']);
    $admin->departmentAccessScopes()->sync([$sales->id]);

    expect($admin->hasPermission('customer_invoices.operational_reconciliation_reference'))->toBeTrue()
        ->and(app(OperationalReconciliationAuthorization::class)->canReferenceInInvoice($admin))->toBeTrue();

    $this->actingAs($admin)->get(route('sales.customer-invoices.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('operationalReconciliations'));
});

function invoicePayload(Customer $customer, CustomerPurchaseOrder $po, array $overrides = []): array
{
    return array_replace([
        'customer_id' => $customer->id,
        'customer_purchase_order_id' => $po->id,
        'draft_date' => '2026-11-09',
        'currency' => $po->currency,
    ], $overrides);
}

function invoiceOperationalReconciliation(Customer $customer, User $actor): OperationalReconciliation
{
    $unit = FleetUnit::query()->create(['unit_code' => 'INV-'.Str::upper(Str::random(8)), 'license_plate' => 'B '.random_int(1000, 9999).' '.Str::upper(Str::random(3)), 'unit_name' => 'Invoice test unit', 'created_by' => $actor->id]);
    $schedule = OperationalSchedule::query()->create(['schedule_reference' => 'INV-SCH-'.Str::upper(Str::random(6)), 'scheduled_at' => now(), 'customer_id' => $customer->id, 'fleet_unit_id' => $unit->id, 'driver_name' => 'Driver', 'route_description' => 'Route', 'status' => 'draft', 'created_by' => $actor->id]);
    $note = DeliveryNote::query()->create(['delivery_uuid' => (string) Str::uuid(), 'operational_schedule_id' => $schedule->id, 'customer_id' => $customer->id, 'delivery_date' => '2026-11-09', 'origin_address' => 'Origin', 'destination_address' => 'Destination', 'status' => 'recorded', 'created_by' => $actor->id, 'customer_snapshot' => ['name' => $customer->name], 'po_snapshot' => null, 'delivery_snapshot' => ['status' => 'recorded']]);
    $reconciliation = OperationalReconciliation::query()->create(['reconciliation_uuid' => (string) Str::uuid(), 'customer_id' => $customer->id, 'created_by' => $actor->id]);
    $reconciliation->deliveryNotes()->attach($note->id);

    return $reconciliation;
}

it('creates a draft only when Trading has recorded delivery evidence and records audit without billability claims', function () {
    $actor = invoiceActor(['customer_invoices.view', 'customer_invoices.create', 'customer_pos.view']);
    $customer = invoiceCustomer('Snapshot customer');
    $po = invoicePo($customer, $actor, withDeliveryEvidence: false);

    $this->actingAs($actor)->get(route('sales.customer-invoices.create'))
        ->assertInertia(fn ($page) => $page->where('purchaseOrders', []));
    $this->actingAs($actor)->post(route('sales.customer-invoices.store'), invoicePayload($customer, $po))
        ->assertSessionHasErrors('customer_purchase_order_id');
    expect(CustomerInvoice::query()->count())->toBe(0);

    // A separate PO with recorded evidence linked directly to it is eligible.
    $poWithEvidence = invoicePo($customer, $actor);

    $this->actingAs($actor)->post(route('sales.customer-invoices.store'), invoicePayload($customer, $poWithEvidence, ['total_amount' => '0.01']))
        ->assertRedirect();

    $invoice = CustomerInvoice::query()->with('purchaseOrders')->firstOrFail();
    expect($invoice->total_amount)->toBe('1234.56')
        ->and($invoice->currency)->toBe('IDR')
        ->and($invoice->status)->toBe('draft')
        ->and($invoice->invoice_snapshot['billability_assessment'])->toBe('not_assessed')
        ->and($invoice->invoice_snapshot['delivery_evidence_reviewed'])->toBeFalse()
        ->and($invoice->purchaseOrders->first()->pivot->purchase_order_snapshot['order_amount_reference'])->toBe('1234.56')
        ->and(AuditLog::query()->where('action', 'customer_invoice.draft_created')->count())->toBe(1);
});

it('adds an optional matching Operational Reconciliation reference without changing the PO-based invoice draft', function () {
    $actor = invoiceActor(['customer_invoices.view', 'customer_invoices.create', 'customer_invoices.operational_reconciliation_reference', 'customer_pos.view']);
    $customer = invoiceCustomer('Operational invoice customer');
    $po = invoicePo($customer, $actor, '9876.54', 'IDR');
    $reconciliation = invoiceOperationalReconciliation($customer, $actor);

    $this->actingAs($actor)->post(route('sales.customer-invoices.store'), invoicePayload($customer, $po, ['operational_reconciliation_ids' => [$reconciliation->id]]))->assertRedirect();
    $invoice = CustomerInvoice::query()->with(['purchaseOrders', 'operationalReconciliations'])->firstOrFail();
    expect($invoice->total_amount)->toBe('9876.54')
        ->and($invoice->currency)->toBe('IDR')
        ->and($invoice->status)->toBe('draft')
        ->and($invoice->purchaseOrders->first()->id)->toBe($po->id)
        ->and($invoice->operationalReconciliations->modelKeys())->toBe([$reconciliation->id])
        ->and(AuditLog::query()->where('action', 'customer_invoice.draft_created')->whereJsonContains('new_values->operational_reconciliation_ids', $reconciliation->id)->exists())->toBeTrue();
});

it('rejects Operational Reconciliation references without explicit Sales permission or with another Customer', function () {
    $actor = invoiceActor(['customer_invoices.view', 'customer_invoices.create', 'customer_pos.view']);
    $customer = invoiceCustomer('Invoice reference scope');
    $otherCustomer = invoiceCustomer('Different reconciliation customer');
    $po = invoicePo($customer, $actor);
    $reconciliation = invoiceOperationalReconciliation($customer, $actor);

    $this->actingAs($actor)->post(route('sales.customer-invoices.store'), invoicePayload($customer, $po, ['operational_reconciliation_ids' => [$reconciliation->id]]))->assertForbidden();
    $authorized = invoiceActor(['customer_invoices.view', 'customer_invoices.create', 'customer_invoices.operational_reconciliation_reference', 'customer_pos.view']);
    $authorizedPo = invoicePo($customer, $authorized);
    $corruptReconciliation = invoiceOperationalReconciliation($otherCustomer, $actor);
    $corruptReconciliation->forceFill(['customer_id' => $customer->id])->save();
    $this->actingAs($authorized)->get(route('sales.customer-invoices.create'))
        ->assertInertia(fn ($page) => $page->where('operationalReconciliations', fn ($rows) => collect($rows)->doesntContain('id', $corruptReconciliation->id)));
    $this->actingAs($authorized)->post(route('sales.customer-invoices.store'), invoicePayload($customer, $authorizedPo, ['operational_reconciliation_ids' => [$corruptReconciliation->id]]))->assertSessionHasErrors('operational_reconciliation_ids');
    expect(CustomerInvoice::query()->count())->toBe(0);
});

it('rejects customer and currency mismatches and does not create an invoice', function () {
    $actor = invoiceActor(['customer_invoices.create', 'customer_pos.view']);
    $customer = invoiceCustomer('Original customer');
    $other = invoiceCustomer('Other customer');
    $po = invoicePo($customer, $actor);

    $this->actingAs($actor)->post(route('sales.customer-invoices.store'), invoicePayload($other, $po))
        ->assertSessionHasErrors('customer_id');
    $this->actingAs($actor)->post(route('sales.customer-invoices.store'), invoicePayload($customer, $po, ['currency' => 'USD']))
        ->assertSessionHasErrors('currency');

    expect(CustomerInvoice::query()->count())->toBe(0);
});

it('enforces PO scope and granular invoice permissions', function () {
    $owner = invoiceActor(['customer_pos.view', 'customer_invoices.create', 'customer_invoices.view']);
    $other = invoiceActor(['customer_pos.view', 'customer_invoices.create', 'customer_invoices.view']);
    $customer = invoiceCustomer('Scoped customer');
    $po = invoicePo($customer, $owner);

    $this->actingAs($other)->post(route('sales.customer-invoices.store'), invoicePayload($customer, $po))->assertForbidden();
    $noInvoicePermission = invoiceActor(['customer_pos.view']);
    $ownedPo = invoicePo($customer, $noInvoicePermission);
    $this->actingAs($noInvoicePermission)->post(route('sales.customer-invoices.store'), invoicePayload($customer, $ownedPo))->assertForbidden();
    $accounting = invoiceActor([], 'ACC');
    $this->actingAs($accounting)->get(route('sales.customer-invoices.index'))->assertForbidden();
});

it('rejects a second draft for one PO and keeps the first historical snapshot immutable', function () {
    $actor = invoiceActor(['customer_invoices.view', 'customer_invoices.create', 'customer_pos.view']);
    $customer = invoiceCustomer('Immutable billing customer');
    $po = invoicePo($customer, $actor);

    DB::connection()->enableQueryLog();
    $this->actingAs($actor)->post(route('sales.customer-invoices.store'), invoicePayload($customer, $po))->assertRedirect();
    expect(collect(DB::connection()->getQueryLog())->pluck('query')
        ->contains(fn (string $query): bool => str_contains(strtolower($query), 'customer_purchase_orders') && str_contains(strtolower($query), 'for update')))->toBeTrue();
    DB::connection()->disableQueryLog();
    $invoice = CustomerInvoice::query()->with('purchaseOrders')->firstOrFail();
    $customer->update(['name' => 'Changed live customer']);
    $po->update(['external_po_number' => 'CHANGED-PO', 'order_amount' => '9876.54']);
    $this->actingAs($actor)->post(route('sales.customer-invoices.store'), invoicePayload($customer, $po))->assertRedirect();
    $this->actingAs($actor)->post(route('sales.customer-invoices.store'), invoicePayload($customer, $po))->assertSessionHasErrors('customer_purchase_order_id');

    $invoices = CustomerInvoice::query()->with('purchaseOrders')->orderBy('id')->get();
    expect($invoices)->toHaveCount(1)
        ->and($invoices[0]->id)->toBe($invoice->id)
        ->and($invoices[0]->total_amount)->toBe('1234.56')
        ->and($invoices[0]->customer_snapshot['name'])->toBe('Immutable billing customer')
        ->and($invoices[0]->purchaseOrders->first()->pivot->purchase_order_snapshot['external_po_number'])->not->toBe('CHANGED-PO');
});

it('does not accept delivery evidence linked to another PO and excludes an already invoiced PO from choices', function (): void {
    $actor = invoiceActor(['customer_invoices.view', 'customer_invoices.create', 'customer_pos.view']);
    $customer = invoiceCustomer('Evidence link customer');
    $targetPo = invoicePo($customer, $actor, withDeliveryEvidence: false);
    $otherPo = invoicePo($customer, $actor);

    $this->actingAs($actor)->post(route('sales.customer-invoices.store'), invoicePayload($customer, $targetPo))
        ->assertSessionHasErrors('customer_purchase_order_id');
    $this->actingAs($actor)->post(route('sales.customer-invoices.store'), invoicePayload($customer, $otherPo))->assertRedirect();
    $this->actingAs($actor)->get(route('sales.customer-invoices.create'))
        ->assertInertia(fn ($page) => $page->where('purchaseOrders', []));
    $this->actingAs($actor)->post(route('sales.customer-invoices.store'), invoicePayload($customer, $otherPo))
        ->assertSessionHasErrors('customer_purchase_order_id');

    expect(CustomerInvoice::query()->count())->toBe(1);
});

it('requires explicit PO-for-invoicing permission for Accounting and explicit invoice permission for Super Admin', function () {
    $owner = invoiceActor(['customer_pos.view']);
    $customer = invoiceCustomer('Explicit permissions customer');
    $po = invoicePo($customer, $owner);
    $accounting = invoiceActor(['customer_invoices.create', 'customer_invoices.view'], 'ACC');
    $this->actingAs($accounting)->post(route('sales.customer-invoices.store'), invoicePayload($customer, $po))->assertForbidden();

    $accountingRole = $accounting->roles()->firstOrFail();
    $accountingRole->permissions()->sync(Permission::query()->whereIn('slug', ['customer_invoices.create', 'customer_invoices.view', 'customer_pos.view_for_invoicing'])->pluck('id'));
    $this->actingAs($accounting)->post(route('sales.customer-invoices.store'), invoicePayload($customer, $po))->assertRedirect();

    $admin = User::factory()->create(['is_active' => true]);
    $adminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();
    $admin->roles()->attach($adminRole->id);
    $adminRole->permissions()->detach(Permission::query()->where('slug', 'customer_invoices.create')->value('id'));
    $this->actingAs($admin)->post(route('sales.customer-invoices.store'), invoicePayload($customer, $po))->assertForbidden();
    $adminRole->permissions()->syncWithoutDetaching(Permission::query()->where('slug', 'customer_invoices.create')->pluck('id'));
    $this->actingAs($admin)->post(route('sales.customer-invoices.store'), invoicePayload($customer, $po))->assertRedirect();
});

it('supports authorized search, pagination, and detail', function () {
    $actor = invoiceActor(['customer_invoices.view', 'customer_invoices.create', 'customer_pos.view']);
    $customer = invoiceCustomer('Searchable billing customer');
    $po = invoicePo($customer, $actor);
    $this->actingAs($actor)->post(route('sales.customer-invoices.store'), invoicePayload($customer, $po))->assertRedirect();
    $invoice = CustomerInvoice::query()->firstOrFail();

    $this->actingAs($actor)->get(route('sales.customer-invoices.index', ['search' => $po->external_po_number]))->assertOk();
    $this->actingAs($actor)->get(route('sales.customer-invoices.show', $invoice))->assertOk();
});
