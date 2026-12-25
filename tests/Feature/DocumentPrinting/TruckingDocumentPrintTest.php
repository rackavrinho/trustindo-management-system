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
use App\Models\TruckingCalculation;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(fn () => $this->seed(RbacSeeder::class));

function phase4bPrintUser(array $permissions, string $department = 'OPS'): User
{
    $dept = Department::query()->firstOrCreate(['code' => $department], ['name' => $department, 'is_active' => true]);
    $position = $dept->positions()->create(['name' => 'Phase 4B print staff', 'code' => 'P4B-'.Str::random(8), 'is_active' => true]);
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'position_id' => $position->id]);
    $role = Role::query()->create(['name' => 'Phase 4B print role', 'slug' => 'p4bp_'.Str::lower(Str::random(12))]);
    $role->permissions()->sync(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
    $user->roles()->attach($role->id);

    return $user;
}

function phase4bPrintCustomer(string $name = 'Phase 4B Customer'): Customer
{
    return Customer::query()->create(['customer_code' => 'P4B-'.Str::upper(Str::random(6)), 'name' => $name]);
}

function phase4bPrintTruckingQuotation(Customer $customer, User $creator): Quotation
{
    $calculation = TruckingCalculation::query()->create([
        'calculation_uuid' => (string) Str::uuid(), 'customer_id' => $customer->id, 'created_by' => $creator->id,
        'status' => 'calculated', 'currency' => 'IDR', 'vehicle_unit' => 'Truck', 'input_snapshot' => [],
        'cost_breakdown_snapshot' => [], 'result_snapshot' => ['selling_price' => '500.00'], 'total_capital' => '400.00',
        'markup_percent' => '25.0000', 'markup_amount' => '100.00', 'selling_price' => '500.00',
    ]);

    return Quotation::query()->create([
        'quotation_uuid' => (string) Str::uuid(), 'customer_id' => $customer->id, 'trucking_calculation_id' => $calculation->id,
        'created_by' => $creator->id, 'status' => 'released', 'currency' => 'IDR', 'title' => 'Released Trucking quote',
        'customer_snapshot' => ['name' => $customer->name], 'source_snapshot' => ['type' => 'trucking'],
        'price_snapshot' => ['currency' => 'IDR', 'total' => '500.00'], 'total_amount' => '500.00',
    ]);
}

function phase4bPrintTradingQuotation(Customer $customer, User $creator): Quotation
{
    $calculation = TradingCalculation::query()->create([
        'calculation_uuid' => (string) Str::uuid(), 'customer_id' => $customer->id, 'created_by' => $creator->id,
        'transaction_name' => 'Trading goods', 'status' => 'draft', 'currency' => 'IDR', 'input_snapshot' => [],
        'items_snapshot' => ['items' => []], 'costs_snapshot' => ['additional_costs' => []],
        'result_snapshot' => ['selling_price' => '500.00'], 'total_capital' => '400.00',
        'markup_percent' => '25.0000', 'markup_amount' => '100.00', 'selling_price' => '500.00',
    ]);

    return Quotation::query()->create([
        'quotation_uuid' => (string) Str::uuid(), 'customer_id' => $customer->id, 'trading_calculation_id' => $calculation->id,
        'created_by' => $creator->id, 'status' => 'released', 'currency' => 'IDR', 'title' => 'Released Trading quote',
        'customer_snapshot' => ['name' => $customer->name], 'source_snapshot' => ['type' => 'trading'],
        'price_snapshot' => ['currency' => 'IDR', 'total' => '500.00'], 'total_amount' => '500.00',
    ]);
}

function phase4bPrintPo(Customer $customer, User $owner, Quotation ...$quotations): CustomerPurchaseOrder
{
    $po = CustomerPurchaseOrder::query()->create([
        'customer_id' => $customer->id, 'external_po_number' => 'P4B-PO-'.Str::upper(Str::random(6)),
        'po_date' => '2026-11-20', 'received_at' => '2026-11-21 09:00:00+07:00', 'currency' => 'IDR',
        'order_amount' => '800.00', 'status' => 'recorded', 'received_by' => $owner->id,
        'customer_snapshot' => ['name' => $customer->name], 'po_snapshot' => ['external_po_number' => 'PO current'],
    ]);
    foreach ($quotations as $quotation) {
        $po->quotations()->attach($quotation->id, ['quotation_snapshot' => ['quotation_uuid' => $quotation->quotation_uuid]]);
    }

    return $po;
}

function phase4bPrintSchedule(Customer $customer, User $creator, Quotation $quotation, string $reference, ?string $plannedDriver = 'Planned Driver'): OperationalSchedule
{
    $unit = FleetUnit::query()->create([
        'unit_code' => 'P4B-'.Str::upper(Str::random(6)), 'license_plate' => 'P4B '.Str::upper(Str::random(4)).' XYZ',
        'unit_name' => 'Planned fleet unit', 'created_by' => $creator->id,
    ]);

    return OperationalSchedule::query()->create([
        'schedule_reference' => $reference, 'scheduled_at' => '2026-11-22 08:00:00+07:00',
        'customer_id' => $customer->id, 'quotation_id' => $quotation->id, 'fleet_unit_id' => $unit->id,
        'driver_name' => $plannedDriver, 'route_description' => 'Planned route must not replace actual route',
        'status' => 'draft', 'created_by' => $creator->id,
    ]);
}

function phase4bPrintDeliveryNote(Customer $customer, User $creator, OperationalSchedule $schedule, int $index = 1): DeliveryNote
{
    return DeliveryNote::query()->create([
        'delivery_uuid' => (string) Str::uuid(), 'operational_schedule_id' => $schedule->id,
        'customer_id' => $customer->id, 'delivery_date' => '2026-11-2'.($index % 8 + 1),
        'origin_address' => "Actual origin {$index}", 'destination_address' => "Actual destination {$index}",
        'vehicle_details' => "Actual vehicle {$index}", 'driver_name' => "Actual driver {$index}",
        'recipient_name' => 'Recorded recipient', 'notes' => 'Actual delivery note', 'status' => 'recorded',
        'created_by' => $creator->id, 'customer_snapshot' => ['name' => $customer->name], 'po_snapshot' => null,
        'delivery_snapshot' => [
            'delivery_date' => '2026-11-2'.($index % 8 + 1), 'origin_address' => "Actual origin {$index}",
            'destination_address' => "Actual destination {$index}", 'vehicle_details' => "Actual vehicle {$index}",
            'driver_name' => "Actual driver {$index}", 'status' => 'recorded',
        ],
    ]);
}

function phase4bPrintReconciliation(Customer $customer, User $creator, array $notes): OperationalReconciliation
{
    $reconciliation = OperationalReconciliation::query()->create([
        'reconciliation_uuid' => (string) Str::uuid(), 'customer_id' => $customer->id, 'created_by' => $creator->id,
    ]);
    $reconciliation->deliveryNotes()->attach(collect($notes)->map(fn (DeliveryNote $note): int => $note->id)->all());

    return $reconciliation;
}

function phase4bPrintInvoice(CustomerPurchaseOrder $po, User $owner): CustomerInvoice
{
    $invoice = CustomerInvoice::query()->create([
        'invoice_uuid' => (string) Str::uuid(), 'customer_id' => $po->customer_id, 'created_by' => $owner->id,
        'draft_date' => '2026-11-25', 'currency' => 'IDR', 'total_amount' => '800.00', 'status' => 'draft',
        'customer_snapshot' => ['name' => 'Invoice customer snapshot'],
        'billing_snapshot' => ['customer_name' => 'Invoice customer snapshot'],
        'invoice_snapshot' => ['status' => 'draft', 'billability_assessment' => 'not_assessed'],
    ]);
    $invoice->purchaseOrders()->attach($po->id, ['purchase_order_snapshot' => [
        'external_po_number' => 'INVOICE-PO-SNAPSHOT', 'po_date' => '2026-11-20',
        'currency' => 'IDR', 'order_amount_reference' => '800.00',
    ]]);

    return $invoice;
}

it('renders authorized Operational Reconciliation with actual notes, distinct schedules, and no mutation', function () {
    $ops = phase4bPrintUser(['operational_reconciliations.view']);
    $customer = phase4bPrintCustomer();
    $quotation = phase4bPrintTruckingQuotation($customer, $ops);
    $firstSchedule = phase4bPrintSchedule($customer, $ops, $quotation, 'P4B-SCH-001');
    $secondSchedule = phase4bPrintSchedule($customer, $ops, $quotation, 'P4B-SCH-002');
    $notes = [];
    for ($index = 1; $index <= 12; $index++) {
        $schedule = $index % 2 === 0 ? $secondSchedule : $firstSchedule;
        $notes[] = phase4bPrintDeliveryNote($customer, $ops, $schedule, $index);
    }
    $notes[0]->forceFill([
        'driver_name' => '<img src=x onerror=alert(1)>',
        'delivery_snapshot' => ['delivery_date' => '2026-11-22', 'origin_address' => 'Actual origin 1', 'destination_address' => 'Actual destination 1', 'vehicle_details' => 'Actual vehicle 1', 'driver_name' => '<img src=x onerror=alert(1)>'],
    ])->save();
    $notes[0]->items()->create([
        'description' => 'Fixture item', 'quantity' => '1.0000', 'unit' => 'trip', 'item_snapshot' => ['description' => 'Fixture item'],
    ]);
    $reconciliation = phase4bPrintReconciliation($customer, $ops, $notes);
    $before = [
        $reconciliation->fresh()->customer_id,
        $reconciliation->deliveryNotes()->count(),
        DeliveryNote::query()->count(),
        AuditLog::query()->count(),
    ];

    $this->actingAs($ops)->get(route('operational.reconciliations.show', $reconciliation))
        ->assertInertia(fn ($page) => $page->where('canPrintPreview', true));
    $previewResponse = $this->actingAs($ops)->get(route('operational.reconciliations.print-preview', $reconciliation));
    $previewResponse
        ->assertOk()->assertHeader('Cache-Control', 'max-age=0, no-store, private')
        ->assertDontSee('mcp.figma.com')->assertDontSee('https://')
        ->assertDontSee('<img src=x onerror=alert(1)>', false)
        ->assertDontSee('Planned Driver', false)
        ->assertInertia(fn ($page) => $page->component('documents/operational-reconciliation-print')
            ->missing('auth.user.email')
            ->missing('auth.canViewCustomerInvoices')
            ->where('document.customer', $customer->name)
            ->where('document.deliveryNoteCount', 12)
            ->where('document.scheduleCount', 2)
            ->where('document.deliveryNotes.2.origin', 'Actual origin 1')
            ->where('document.deliveryNotes.2.scheduleReference', 'P4B-SCH-001')
            ->where('document.deliveryNotes.2.quotationReference', $quotation->quotation_uuid));
    preg_match('/<script data-page="app" type="application\/json">(.*?)<\/script>/s', $previewResponse->getContent(), $pageData);
    $page = json_decode($pageData[1] ?? '', true, 512, JSON_THROW_ON_ERROR);
    expect($pageData[1] ?? null)->not->toBeNull()
        ->and($pageData[1])->not->toContain('<')
        ->and(collect(data_get($page, 'props.document.deliveryNotes', []))->contains(
            fn (array $deliveryNote): bool => ($deliveryNote['driver'] ?? null) === '<img src=x onerror=alert(1)>'
        ))->toBeTrue();
    $this->actingAs($ops)->get(route('operational.reconciliations.print-preview', $reconciliation))->assertOk();

    expect([
        $reconciliation->fresh()->customer_id,
        $reconciliation->deliveryNotes()->count(),
        DeliveryNote::query()->count(),
        AuditLog::query()->count(),
    ])->toBe($before);
});

it('shows the Operational Reconciliation print action when its authorized preview is eligible', function () {
    $ops = phase4bPrintUser(['operational_reconciliations.view'], 'OPS');
    $customer = phase4bPrintCustomer('One-page visual fixture');
    $quotation = phase4bPrintTruckingQuotation($customer, $ops);
    $schedule = phase4bPrintSchedule($customer, $ops, $quotation, 'P4C-ONE-PAGE');
    $note = phase4bPrintDeliveryNote($customer, $ops, $schedule);
    $reconciliation = phase4bPrintReconciliation($customer, $ops, [$note]);

    $this->actingAs($ops)->get(route('operational.reconciliations.show', $reconciliation))
        ->assertInertia(fn ($page) => $page->where('canPrintPreview', true));

    $response = $this->actingAs($ops)->get(route('operational.reconciliations.print-preview', $reconciliation));
    $response->assertOk()->assertHeader('Cache-Control', 'max-age=0, no-store, private')
        ->assertInertia(fn ($page) => $page->component('documents/operational-reconciliation-print')
            ->where('document.deliveryNoteCount', 1)
            ->where('document.deliveryNotes.0.driver', 'Actual driver 1'));
});

it('denies Operational Reconciliation print to users outside Operational scope and without explicit permission', function () {
    $ops = phase4bPrintUser(['operational_reconciliations.view']);
    $customer = phase4bPrintCustomer();
    $quotation = phase4bPrintTruckingQuotation($customer, $ops);
    $schedule = phase4bPrintSchedule($customer, $ops, $quotation, 'P4B-SCH-DENY');
    $note = phase4bPrintDeliveryNote($customer, $ops, $schedule);
    $reconciliation = phase4bPrintReconciliation($customer, $ops, [$note]);

    $salesWithPermissionOnly = phase4bPrintUser(['operational_reconciliations.view'], 'SALES');
    $accountingBankReconciliationUser = phase4bPrintUser(['reconciliation.view'], 'ACC');
    $opsWithoutPermission = phase4bPrintUser(['operational_schedules.view'], 'OPS');
    $this->actingAs($salesWithPermissionOnly)->get(route('operational.reconciliations.print-preview', $reconciliation))->assertForbidden();
    $this->actingAs($accountingBankReconciliationUser)->get(route('operational.reconciliations.print-preview', $reconciliation))->assertForbidden();
    $this->actingAs($opsWithoutPermission)->get(route('operational.reconciliations.print-preview', $reconciliation))->assertForbidden();

    $adminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();
    $permissionId = Permission::query()->where('slug', 'operational_reconciliations.view')->value('id');
    $adminRole->permissions()->detach($permissionId);
    $admin = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $admin->roles()->attach($adminRole->id);
    $this->actingAs($admin)->get(route('operational.reconciliations.print-preview', $reconciliation))->assertForbidden();
});

it('prints an eligible Trucking invoice from its stored amount and authorized matching Reconciliation references', function () {
    $permissions = ['customer_invoices.view', 'customer_pos.view', 'customer_invoices.operational_reconciliation_reference'];
    $sales = phase4bPrintUser($permissions, 'SALES');
    $ops = phase4bPrintUser(['operational_reconciliations.view'], 'OPS');
    $customer = phase4bPrintCustomer('Trucking invoice customer');
    $quotation = phase4bPrintTruckingQuotation($customer, $sales);
    $po = phase4bPrintPo($customer, $sales, $quotation);
    $invoice = phase4bPrintInvoice($po, $sales);
    $invoiceTemplate = DB::table('document_templates')->where('type', 'INVOICE')->first();
    DB::table('document_template_versions')->insert([
        'document_template_id' => $invoiceTemplate->id,
        'version' => 1,
        'content' => json_encode(['heading' => 'Invoice Trucking Aktif', 'introduction' => '', 'footer' => 'Catatan trucking'], JSON_THROW_ON_ERROR),
        'created_by' => null,
        'created_at' => now(),
    ]);
    DB::table('document_templates')->where('id', $invoiceTemplate->id)->update(['version' => 1]);
    $schedule = phase4bPrintSchedule($customer, $ops, $quotation, 'P4B-INV-SCH');
    $note = phase4bPrintDeliveryNote($customer, $ops, $schedule);
    $reconciliation = phase4bPrintReconciliation($customer, $ops, [$note]);
    $invoice->operationalReconciliations()->attach($reconciliation->id);
    $before = [
        $invoice->fresh()->status,
        $invoice->fresh()->total_amount,
        $invoice->fresh()->invoice_snapshot,
        $invoice->purchaseOrders()->count(),
        $invoice->operationalReconciliations()->count(),
        CustomerInvoice::query()->count(),
        DB::table('audit_logs')->count(),
    ];

    $this->actingAs($sales)->get(route('sales.customer-invoices.show', $invoice))
        ->assertInertia(fn ($page) => $page->where('printPreviewContext', 'trucking')
            ->where('invoice.operational_reconciliations.0.reconciliation_uuid', $reconciliation->reconciliation_uuid));
    $previewResponse = $this->actingAs($sales)->get(route('sales.customer-invoices.trucking-print-preview', $invoice));
    $previewResponse
        ->assertOk()->assertHeader('Cache-Control', 'max-age=0, no-store, private')
        ->assertDontSee('mcp.figma.com')->assertDontSee('https://')
        ->assertInertia(fn ($page) => $page->component('documents/sales-customer-invoice-trucking-print')
            ->missing('auth.user.email')
            ->missing('auth.canViewOperationalReconciliations')
            ->where('document.currency', 'IDR')
            ->where('document.totalAmount', '800.00')
            ->where('document.purchaseOrders.0.number', 'INVOICE-PO-SNAPSHOT')
            ->where('document.reconciliations.0.reference', $reconciliation->reconciliation_uuid)
            ->where('company.logoUrl', asset('brand/trustindo-logo-v2.jpeg'))
            ->where('template.heading', 'Invoice Trucking Aktif')
            ->where('template.introduction', '')
            ->where('template.footer', 'Catatan trucking'));
    $this->actingAs($sales)->get(route('sales.customer-invoices.trucking-print-preview', $invoice))->assertOk();
    expect($sales->hasPermission('settings.view'))->toBeFalse();

    expect([
        $invoice->fresh()->status,
        $invoice->fresh()->total_amount,
        $invoice->fresh()->invoice_snapshot,
        $invoice->purchaseOrders()->count(),
        $invoice->operationalReconciliations()->count(),
        CustomerInvoice::query()->count(),
        DB::table('audit_logs')->count(),
    ])->toBe($before);
});

it('does not expose Trucking Invoice references to Sales without the explicit reference permission', function () {
    $sales = phase4bPrintUser(['customer_invoices.view', 'customer_pos.view'], 'SALES');
    $ops = phase4bPrintUser(['operational_reconciliations.view'], 'OPS');
    $customer = phase4bPrintCustomer();
    $quotation = phase4bPrintTruckingQuotation($customer, $sales);
    $po = phase4bPrintPo($customer, $sales, $quotation);
    $invoice = phase4bPrintInvoice($po, $sales);
    $schedule = phase4bPrintSchedule($customer, $ops, $quotation, 'P4B-SCOPE-SCH');
    $reconciliation = phase4bPrintReconciliation($customer, $ops, [phase4bPrintDeliveryNote($customer, $ops, $schedule)]);
    $invoice->operationalReconciliations()->attach($reconciliation->id);

    $this->actingAs($sales)->get(route('sales.customer-invoices.show', $invoice))
        ->assertInertia(fn ($page) => $page->where('printPreviewContext', null)
            ->has('invoice.operational_reconciliations', 0)
            ->where('printPreviewNotice', null));
    $this->actingAs($sales)->get(route('sales.customer-invoices.trucking-print-preview', $invoice))
        ->assertNotFound()->assertDontSee($reconciliation->reconciliation_uuid);
});

it('keeps unlinked Trucking, legacy, mixed, and contradictory invoices out of an automatic print context', function () {
    $sales = phase4bPrintUser(['customer_invoices.view', 'customer_pos.view', 'customer_invoices.operational_reconciliation_reference'], 'SALES');
    $ops = phase4bPrintUser(['operational_reconciliations.view'], 'OPS');
    $customer = phase4bPrintCustomer();
    $truckingQuotation = phase4bPrintTruckingQuotation($customer, $sales);
    $tradingQuotation = phase4bPrintTradingQuotation($customer, $sales);
    $truckingPo = phase4bPrintPo($customer, $sales, $truckingQuotation);
    $truckingInvoice = phase4bPrintInvoice($truckingPo, $sales);
    $this->actingAs($sales)->get(route('sales.customer-invoices.show', $truckingInvoice))
        ->assertInertia(fn ($page) => $page->where('printPreviewContext', null)
            ->where('printPreviewNotice', 'Preview Invoice Trucking memerlukan referensi Rekonsil Operational yang sah.'));
    $this->actingAs($sales)->get(route('sales.customer-invoices.print-preview', $truckingInvoice))->assertNotFound();
    $this->actingAs($sales)->get(route('sales.customer-invoices.trucking-print-preview', $truckingInvoice))->assertNotFound();

    $legacyPo = phase4bPrintPo($customer, $sales);
    $legacyInvoice = phase4bPrintInvoice($legacyPo, $sales);
    $this->actingAs($sales)->get(route('sales.customer-invoices.show', $legacyInvoice))
        ->assertInertia(fn ($page) => $page->where('printPreviewContext', null));
    $this->actingAs($sales)->get(route('sales.customer-invoices.print-preview', $legacyInvoice))->assertNotFound();

    $tradingPo = phase4bPrintPo($customer, $sales, $tradingQuotation);
    $tradingInvoice = phase4bPrintInvoice($tradingPo, $sales);
    $schedule = phase4bPrintSchedule($customer, $ops, $truckingQuotation, 'P4B-CONFLICT-SCH');
    $reconciliation = phase4bPrintReconciliation($customer, $ops, [phase4bPrintDeliveryNote($customer, $ops, $schedule)]);
    $tradingInvoice->operationalReconciliations()->attach($reconciliation->id);
    $this->actingAs($sales)->get(route('sales.customer-invoices.show', $tradingInvoice))
        ->assertInertia(fn ($page) => $page->where('printPreviewContext', null)
            ->where('printPreviewNotice', 'Referensi Customer PO dan Rekonsil memiliki konteks yang bertentangan; preview tidak tersedia.'));
    $this->actingAs($sales)->get(route('sales.customer-invoices.print-preview', $tradingInvoice))->assertNotFound();

    $mixedPo = phase4bPrintPo($customer, $sales, $truckingQuotation, $tradingQuotation);
    $mixedInvoice = phase4bPrintInvoice($mixedPo, $sales);
    $this->actingAs($sales)->get(route('sales.customer-invoices.show', $mixedInvoice))
        ->assertInertia(fn ($page) => $page->where('printPreviewContext', null));
    $this->actingAs($sales)->get(route('sales.customer-invoices.trucking-print-preview', $mixedInvoice))->assertNotFound();
});

it('rejects Sales preview when Operational Reconciliation references another Customer', function () {
    $sales = phase4bPrintUser(['customer_invoices.view', 'customer_pos.view', 'customer_invoices.operational_reconciliation_reference'], 'SALES');
    $ops = phase4bPrintUser(['operational_reconciliations.view'], 'OPS');
    $customer = phase4bPrintCustomer('Invoice Customer');
    $otherCustomer = phase4bPrintCustomer('Different Reconciliation Customer');
    $quotation = phase4bPrintTruckingQuotation($customer, $sales);
    $po = phase4bPrintPo($customer, $sales, $quotation);
    $invoice = phase4bPrintInvoice($po, $sales);
    $schedule = phase4bPrintSchedule($customer, $ops, $quotation, 'P4B-INVALID-SCH');
    $reconciliation = phase4bPrintReconciliation($customer, $ops, [phase4bPrintDeliveryNote($customer, $ops, $schedule)]);
    $invoice->operationalReconciliations()->attach($reconciliation->id);
    $reconciliation->forceFill(['customer_id' => $otherCustomer->id])->save();

    $this->actingAs($sales)->get(route('sales.customer-invoices.show', $invoice))
        ->assertInertia(fn ($page) => $page->where('printPreviewContext', null)
            ->has('invoice.operational_reconciliations', 0));
    $this->actingAs($sales)->get(route('sales.customer-invoices.trucking-print-preview', $invoice))->assertNotFound();
});
