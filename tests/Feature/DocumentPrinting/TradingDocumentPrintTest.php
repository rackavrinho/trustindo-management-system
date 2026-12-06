<?php

use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\CustomerPurchaseOrder;
use App\Models\DeliveryNote;
use App\Models\Department;
use App\Models\FleetUnit;
use App\Models\OperationalSchedule;
use App\Models\Permission;
use App\Models\Quotation;
use App\Models\Role;
use App\Models\TradingCalculation;
use App\Models\TruckingCalculation;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RbacSeeder::class);
});

function documentPrintSalesUser(array $permissions, string $departmentCode = 'SALES'): User
{
    $department = Department::query()->firstOrCreate(['code' => $departmentCode], ['name' => $departmentCode, 'is_active' => true]);
    $position = $department->positions()->create(['name' => 'Document print staff', 'code' => 'DPS-'.Str::random(8), 'is_active' => true]);
    $user = User::factory()->create(['is_active' => true, 'position_id' => $position->id]);
    $role = Role::query()->create(['name' => 'Document print role', 'slug' => 'dpr_'.Str::lower(Str::random(12))]);
    $role->permissions()->sync(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
    $user->roles()->attach($role->id);

    return $user;
}

function documentPrintTradingPo(User $owner, string $name = 'Print Customer'): CustomerPurchaseOrder
{
    $customer = Customer::query()->create(['name' => $name]);
    $po = CustomerPurchaseOrder::query()->create([
        'customer_id' => $customer->id,
        'external_po_number' => 'PRINT-PO-'.Str::upper(Str::random(5)),
        'po_date' => '2026-11-10',
        'received_at' => '2026-11-11 10:00:00+07:00',
        'currency' => 'IDR',
        'order_amount' => '1234.56',
        'status' => 'recorded',
        'received_by' => $owner->id,
        'customer_snapshot' => ['name' => $name],
        'po_snapshot' => ['external_po_number' => 'source-po'],
    ]);
    $source = TradingCalculation::query()->create([
        'calculation_uuid' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'created_by' => $owner->id,
        'transaction_name' => 'Trading goods',
        'status' => 'draft',
        'currency' => 'IDR',
        'input_snapshot' => [],
        'items_snapshot' => ['items' => []],
        'costs_snapshot' => ['additional_costs' => []],
        'result_snapshot' => ['selling_price' => '1234.56'],
        'total_capital' => '1000.00',
        'markup_percent' => '23.4560',
        'markup_amount' => '234.56',
        'selling_price' => '1234.56',
    ]);
    $quotation = Quotation::query()->create([
        'quotation_uuid' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'trading_calculation_id' => $source->id,
        'created_by' => $owner->id,
        'status' => 'released',
        'currency' => 'IDR',
        'title' => 'Trading quotation',
        'customer_snapshot' => ['name' => $name],
        'source_snapshot' => ['type' => 'trading'],
        'price_snapshot' => ['currency' => 'IDR', 'total' => '1234.56'],
        'total_amount' => '1234.56',
    ]);
    $po->quotations()->attach($quotation->id, ['quotation_snapshot' => ['quotation_uuid' => $quotation->quotation_uuid]]);

    return $po;
}

function documentPrintInvoice(CustomerPurchaseOrder $po, User $creator, array $overrides = []): CustomerInvoice
{
    $invoice = CustomerInvoice::query()->create(array_replace([
        'invoice_uuid' => (string) Str::uuid(),
        'customer_id' => $po->customer_id,
        'created_by' => $creator->id,
        'draft_date' => '2026-11-15',
        'currency' => 'IDR',
        'total_amount' => '1234.56',
        'status' => 'draft',
        'customer_snapshot' => ['name' => 'Snapshot Customer'],
        'billing_snapshot' => ['billing_eligibility' => 'not_assessed'],
        'invoice_snapshot' => ['status' => 'draft', 'billability_assessment' => 'not_assessed'],
    ], $overrides));
    $invoice->purchaseOrders()->attach($po->id, ['purchase_order_snapshot' => [
        'external_po_number' => 'SNAPSHOT-PRINT-PO',
        'po_date' => '2026-10-01',
        'currency' => 'IDR',
        'order_amount_reference' => '1234.56',
    ]]);

    return $invoice;
}

it('renders an authorized Trading delivery note from snapshots and does not mutate it', function () {
    $user = documentPrintSalesUser(['delivery_notes.view', 'customer_pos.view']);
    $po = documentPrintTradingPo($user, '<img src=x onerror=alert(1)>');
    $note = DeliveryNote::query()->create([
        'delivery_uuid' => (string) Str::uuid(), 'customer_purchase_order_id' => $po->id, 'customer_id' => $po->customer_id,
        'delivery_date' => '2026-11-12', 'origin_address' => 'Live origin', 'destination_address' => 'Live destination',
        'vehicle_details' => 'Truck snapshot', 'driver_name' => 'Driver snapshot', 'recipient_name' => 'Recipient snapshot',
        'notes' => '<img src=x onerror=alert(1)>',
        'status' => 'recorded', 'created_by' => $user->id,
        'customer_snapshot' => ['name' => 'Snapshot delivery customer'], 'po_snapshot' => ['external_po_number' => 'SNAPSHOT-DELIVERY-PO'],
        'delivery_snapshot' => ['delivery_date' => '2026-11-12', 'origin_address' => 'Snapshot origin', 'destination_address' => 'Snapshot destination', 'vehicle_details' => 'Snapshot vehicle', 'driver_name' => 'Snapshot driver', 'notes' => '<img src=x onerror=alert(1)>', 'items' => [['description' => 'Snapshot item', 'quantity' => '2.5000', 'unit' => 'box']], 'status' => 'recorded'],
    ]);
    $note->items()->create(['description' => 'Live item', 'quantity' => '9.0000', 'unit' => 'live', 'item_snapshot' => ['description' => 'Snapshot item', 'quantity' => '2.5000', 'unit' => 'box']]);
    $note->refresh();
    $before = [$note->status, $note->delivery_snapshot, $note->items()->count(), DB::table('audit_logs')->count()];

    $this->actingAs($user)->get(route('sales.delivery-notes.show', $note))
        ->assertInertia(fn ($page) => $page->where('canPrintPreview', true));
    $previewResponse = $this->actingAs($user)->get(route('sales.delivery-notes.print-preview', $note));
    $previewResponse
        ->assertOk()->assertHeader('Cache-Control', 'max-age=0, no-store, private')
        ->assertDontSee('mcp.figma.com')
        ->assertDontSee('https://')
        ->assertDontSee('<img src=x onerror=alert(1)>', false)
        ->assertInertia(fn ($page) => $page->component('documents/sales-delivery-note-print')
            ->missing('auth.user.email')
            ->missing('auth.canViewCustomerPos')
            ->where('document.customer', 'Snapshot delivery customer')
            ->where('document.poNumber', 'SNAPSHOT-DELIVERY-PO')
            ->where('document.destination', 'Snapshot destination')
            ->where('document.origin', 'Snapshot origin')
            ->where('document.vehicle', 'Snapshot vehicle')
            ->where('document.driver', 'Snapshot driver')
            ->where('document.notes', '<img src=x onerror=alert(1)>')
            ->where('document.items.0.quantity', '2.5000'));
    preg_match('/<script data-page="app" type="application\/json">(.*?)<\/script>/s', $previewResponse->getContent(), $pageData);
    expect($pageData[1] ?? null)->not->toBeNull()
        ->and($pageData[1])->not->toContain('<')
        ->and(data_get(json_decode($pageData[1], true, 512, JSON_THROW_ON_ERROR), 'props.document.notes'))
        ->toBe('<img src=x onerror=alert(1)>');
    $this->actingAs($user)->get(route('sales.delivery-notes.print-preview', $note))->assertOk();

    expect([$note->fresh()->status, $note->fresh()->delivery_snapshot, $note->items()->count(), DB::table('audit_logs')->count()])->toBe($before);
});

it('denies unauthorized, out-of-scope and Operational delivery notes on the Sales print route', function () {
    $owner = documentPrintSalesUser(['delivery_notes.view', 'customer_pos.view']);
    $other = documentPrintSalesUser(['delivery_notes.view', 'customer_pos.view']);
    $po = documentPrintTradingPo($owner);
    $salesNote = DeliveryNote::query()->create([
        'delivery_uuid' => (string) Str::uuid(), 'customer_purchase_order_id' => $po->id, 'customer_id' => $po->customer_id,
        'delivery_date' => '2026-11-12', 'origin_address' => 'Origin', 'destination_address' => 'Destination',
        'status' => 'recorded', 'created_by' => $owner->id, 'customer_snapshot' => ['name' => 'Customer'],
        'po_snapshot' => ['external_po_number' => 'PO'], 'delivery_snapshot' => ['status' => 'recorded'],
    ]);
    $unit = FleetUnit::query()->create(['unit_code' => 'PRINT-'.Str::upper(Str::random(6)), 'license_plate' => 'B 1234 XYZ', 'unit_name' => 'Print Truck', 'created_by' => $owner->id]);
    $schedule = OperationalSchedule::query()->create([
        'schedule_reference' => 'PRINT-SCH-'.Str::upper(Str::random(6)), 'scheduled_at' => now(), 'customer_id' => $po->customer_id,
        'fleet_unit_id' => $unit->id, 'driver_name' => 'Driver', 'route_description' => 'Route', 'status' => 'draft', 'created_by' => $owner->id,
    ]);
    $operationalNote = DeliveryNote::query()->create([
        'delivery_uuid' => (string) Str::uuid(), 'operational_schedule_id' => $schedule->id, 'customer_id' => $po->customer_id,
        'delivery_date' => '2026-11-12', 'origin_address' => 'Origin', 'destination_address' => 'Destination',
        'status' => 'recorded', 'created_by' => $owner->id, 'customer_snapshot' => ['name' => 'Customer'],
        'delivery_snapshot' => ['status' => 'recorded'],
    ]);

    $this->actingAs($other)->get(route('sales.delivery-notes.print-preview', $salesNote))->assertForbidden();
    $this->actingAs($owner)->get(route('sales.delivery-notes.print-preview', $operationalNote))->assertForbidden();
    $withoutPermission = documentPrintSalesUser(['customer_pos.view']);
    $this->actingAs($withoutPermission)->get(route('sales.delivery-notes.print-preview', $salesNote))->assertForbidden();
});

it('prints draft Trading invoices using stored snapshots without issuing or mutating them', function () {
    $user = documentPrintSalesUser(['customer_invoices.view', 'customer_pos.view']);
    $po = documentPrintTradingPo($user);
    $invoice = documentPrintInvoice($po, $user);
    $before = [$invoice->status, $invoice->total_amount, $invoice->invoice_snapshot, DB::table('customer_invoices')->count(), DB::table('audit_logs')->count()];

    $this->actingAs($user)->get(route('sales.customer-invoices.show', $invoice))
        ->assertInertia(fn ($page) => $page->where('printPreviewContext', 'trading'));
    $previewResponse = $this->actingAs($user)->get(route('sales.customer-invoices.print-preview', $invoice));
    $previewResponse
        ->assertOk()->assertHeader('Cache-Control', 'max-age=0, no-store, private')
        ->assertDontSee('mcp.figma.com')
        ->assertDontSee('https://')
        ->assertInertia(fn ($page) => $page->component('documents/sales-customer-invoice-print')
            ->where('document.customer', 'Snapshot Customer')
            ->where('document.purchaseOrders.0.number', 'SNAPSHOT-PRINT-PO')
            ->where('document.totalAmount', '1234.56'));
    $this->actingAs($user)->get(route('sales.customer-invoices.print-preview', $invoice))->assertOk();

    expect([$invoice->fresh()->status, $invoice->fresh()->total_amount, $invoice->fresh()->invoice_snapshot, DB::table('customer_invoices')->count(), DB::table('audit_logs')->count()])->toBe($before);
});

it('excludes mixed Trading and Trucking invoices and unclassified legacy invoices from Trading print preview', function () {
    $user = documentPrintSalesUser(['customer_invoices.view', 'customer_pos.view']);
    $po = documentPrintTradingPo($user, 'Classification Customer');
    $invoice = documentPrintInvoice($po, $user);
    $trucking = TruckingCalculation::query()->create([
        'calculation_uuid' => (string) Str::uuid(), 'customer_id' => $po->customer_id, 'created_by' => $user->id,
        'status' => 'calculated', 'currency' => 'IDR', 'vehicle_unit' => 'Truck', 'input_snapshot' => [],
        'cost_breakdown_snapshot' => [], 'result_snapshot' => ['selling_price' => '100.00'], 'total_capital' => '100.00',
        'markup_percent' => '0.0000', 'markup_amount' => '0.00', 'selling_price' => '100.00',
    ]);
    $truckingQuotation = Quotation::query()->create([
        'quotation_uuid' => (string) Str::uuid(), 'customer_id' => $po->customer_id, 'trucking_calculation_id' => $trucking->id,
        'created_by' => $user->id, 'status' => 'released', 'currency' => 'IDR', 'customer_snapshot' => ['name' => 'Customer'],
        'source_snapshot' => ['type' => 'trucking'], 'price_snapshot' => ['total' => '100.00'], 'total_amount' => '100.00',
    ]);
    $po->quotations()->attach($truckingQuotation->id, ['quotation_snapshot' => []]);
    $this->actingAs($user)->get(route('sales.customer-invoices.show', $invoice))
        ->assertInertia(fn ($page) => $page->where('printPreviewContext', null));
    $this->actingAs($user)->get(route('sales.customer-invoices.print-preview', $invoice))->assertNotFound();

    $unclassified = CustomerPurchaseOrder::query()->create([
        'customer_id' => $po->customer_id, 'external_po_number' => 'UNCLASSIFIED', 'po_date' => '2026-11-10',
        'received_at' => now(), 'currency' => 'IDR', 'order_amount' => '10.00', 'status' => 'recorded', 'received_by' => $user->id,
        'customer_snapshot' => ['name' => 'Customer'], 'po_snapshot' => [],
    ]);
    $legacyInvoice = documentPrintInvoice($unclassified, $user);
    $this->actingAs($user)->get(route('sales.customer-invoices.print-preview', $legacyInvoice))->assertNotFound();
});
