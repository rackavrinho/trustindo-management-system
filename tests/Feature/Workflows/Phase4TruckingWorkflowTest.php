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
use App\Models\Quotation;
use App\Models\Role;
use App\Models\TruckingCalculation;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

beforeEach(fn () => $this->seed(RbacSeeder::class));

function phase4cTruckingActor(string $departmentCode, array $permissions): User
{
    $department = Department::query()->firstOrCreate(
        ['code' => $departmentCode],
        ['name' => $departmentCode, 'is_active' => true],
    );
    $position = $department->positions()->create([
        'name' => "Phase 4C {$departmentCode} staff",
        'code' => 'P4T-'.Str::upper(Str::random(8)),
        'is_active' => true,
    ]);
    $actor = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'position_id' => $position->id]);
    $roleSlug = $departmentCode === 'SALES' ? 'admin' : 'user';
    $businessRole = Role::query()->where('slug', $roleSlug)->firstOrFail();
    $actor->roles()->attach($businessRole->id);
    $actor->configureModuleAccess(match ($departmentCode) {
        'SALES' => ['sales'],
        'ACC' => ['accounting'],
        'PURCHASING' => ['purchasing'],
        'OPS' => ['operational'],
        default => [],
    });
    if ($roleSlug === 'admin') {
        $actor->departmentAccessScopes()->sync([$department->id]);
    }
    foreach ($permissions as $permission) {
        if (! $actor->hasPermission($permission)) {
            throw new LogicException("Seeded {$roleSlug} role is missing required {$permission} permission for the workflow fixture.");
        }
    }

    return $actor;
}

it('connects a released Trucking Quotation to Schedule, Operational Delivery Note, Reconciliation, and Customer Invoice', function () {
    $sales = phase4cTruckingActor('SALES', [
        'trucking_calculations.view', 'trucking_calculations.create', 'quotations.view', 'quotations.create', 'quotations.release',
        'customers.view', 'customer_pos.view', 'customer_pos.create', 'customer_invoices.view', 'customer_invoices.create',
        'customer_invoices.operational_reconciliation_reference',
    ]);
    $operations = phase4cTruckingActor('OPS', [
        'fleet_units.view', 'operational_schedules.view', 'operational_schedules.create', 'operational_schedules.quotation_reference',
        'operational_delivery_notes.view', 'operational_delivery_notes.create',
        'operational_reconciliations.view', 'operational_reconciliations.create',
    ]);

    $customer = Customer::query()->create(['customer_code' => 'P4CTK-'.Str::upper(Str::random(6)), 'name' => 'Phase 4C Trucking Customer']);
    $ownershipDepartment = config('business_data_lifecycle.quotation_department_ownership_enabled')
        ? ['department_id' => Department::query()->where('code', 'SALES')->value('id')]
        : [];
    $this->actingAs($sales)->post(route('sales.trucking.store'), $ownershipDepartment + [
        'customer_id' => $customer->id, 'vehicle_unit' => 'CDD 6 Roda', 'pickup' => ['name' => 'Warehouse Jakarta'],
        'destinations' => [['name' => 'Destination Bandung', 'distance_km' => '150.0']], 'toll_cost' => '25000.00',
        'costs' => [['code' => 'fuel', 'label' => 'Fuel', 'amount' => '100000.00']],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $calculation = TruckingCalculation::query()->where('created_by', $sales->id)->firstOrFail();

    $this->actingAs($sales)->post(route('sales.quotations.store'), $ownershipDepartment + [
        'source_type' => 'trucking', 'source_id' => $calculation->id, 'customer_id' => $customer->id, 'title' => 'Phase 4C Trucking Quotation',
    ])->assertRedirect();
    $quotation = Quotation::query()->where('created_by', $sales->id)->firstOrFail();
    $this->actingAs($sales)->post(route('sales.quotations.release', $quotation))->assertRedirect();
    $quotation->refresh();
    expect($quotation->status)->toBe('released')
        ->and($quotation->released_by)->toBe($sales->id)
        ->and($quotation->released_at)->not->toBeNull()
        ->and(AuditLog::query()->where('action', 'quotation.released')->where('actor_id', $sales->id)->where('subject_id', $quotation->id)->exists())->toBeTrue()
        ->and(CustomerPurchaseOrder::query()->count())->toBe(0);

    $unit = FleetUnit::query()->create([
        'unit_code' => 'P4CTK-'.Str::upper(Str::random(6)), 'license_plate' => 'B '.random_int(1000, 9999).' '.Str::upper(Str::random(3)),
        'unit_name' => 'Phase 4C Truck', 'created_by' => $operations->id,
    ]);
    $this->actingAs($operations)->post(route('operational.schedules.store'), [
        'scheduled_at' => '2026-12-02T01:00:00.000Z', 'customer_id' => $customer->id, 'quotation_id' => $quotation->id,
        'fleet_unit_id' => $unit->id, 'driver_name' => 'Schedule Driver', 'route_description' => 'Planned route',
    ])->assertRedirect();
    $schedule = OperationalSchedule::query()->where('created_by', $operations->id)->firstOrFail();
    expect(Schema::hasColumn('operational_schedules', 'customer_purchase_order_id'))->toBeFalse()
        ->and($schedule->quotation_id)->toBe($quotation->id)
        ->and($schedule->status)->toBe('draft')
        ->and(CustomerPurchaseOrder::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'operational_schedule.created')->where('actor_id', $operations->id)->where('subject_id', $schedule->id)->whereJsonContains('new_values->quotation_id', $quotation->id)->exists())->toBeTrue();

    $this->actingAs($sales)->post(route('sales.customer-pos.store'), [
        'customer_id' => $customer->id, 'external_po_number' => 'P4C-TRUCKING-PO', 'po_date' => '2026-12-01',
        'received_at' => '2026-12-01 09:00:00+07:00', 'currency' => 'IDR', 'order_amount' => $quotation->total_amount,
        'quotation_ids' => [$quotation->id],
    ])->assertRedirect();
    $customerPo = CustomerPurchaseOrder::query()->where('received_by', $sales->id)->firstOrFail();

    $this->actingAs($operations)->post(route('operational.delivery-notes.store'), [
        'operational_schedule_id' => $schedule->id, 'customer_id' => $customer->id, 'delivery_date' => '2026-12-02',
        'origin_address' => 'Actual origin', 'destination_address' => 'Actual destination', 'vehicle_details' => 'B 1234 XYZ',
        'driver_name' => 'Actual driver', 'notes' => 'Actual trip data',
    ])->assertRedirect();
    $deliveryNote = DeliveryNote::query()->where('operational_schedule_id', $schedule->id)->firstOrFail();
    expect($deliveryNote->status)->toBe('recorded')
        ->and($deliveryNote->customer_id)->toBe($customer->id)
        ->and(AuditLog::query()->where('action', 'delivery_note.recorded')->where('actor_id', $operations->id)->where('subject_id', $deliveryNote->id)->whereJsonContains('new_values->operational_schedule_id', $schedule->id)->exists())->toBeTrue();

    $this->actingAs($operations)->post(route('operational.reconciliations.store'), ['delivery_note_ids' => [$deliveryNote->id]])->assertRedirect();
    $reconciliation = OperationalReconciliation::query()->where('customer_id', $customer->id)->firstOrFail();
    expect($reconciliation->created_by)->toBe($operations->id)
        ->and($reconciliation->deliveryNotes()->whereKey($deliveryNote->id)->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'operational_reconciliation.recorded')->where('actor_id', $operations->id)->where('subject_id', $reconciliation->id)->whereJsonContains('new_values->delivery_note_ids', $deliveryNote->id)->exists())
        ->and(CustomerInvoice::query()->count())->toBe(0);
    $this->actingAs($operations)->get(route('operational.reconciliations.show', $reconciliation))
        ->assertInertia(fn ($page) => $page->where('canPrintPreview', true));
    $this->actingAs($operations)->get(route('operational.reconciliations.print-preview', $reconciliation))
        ->assertOk()->assertHeader('Cache-Control', 'max-age=0, no-store, private');

    $invoiceBefore = CustomerInvoice::query()->count();
    $this->actingAs($sales)->post(route('sales.customer-invoices.store'), [
        'customer_purchase_order_id' => $customerPo->id, 'customer_id' => $customer->id,
        'draft_date' => '2026-12-03', 'currency' => $customerPo->currency,
        'operational_reconciliation_ids' => [$reconciliation->id],
    ])->assertRedirect();
    $invoice = CustomerInvoice::query()->where('created_by', $sales->id)->firstOrFail()->load(['purchaseOrders', 'operationalReconciliations']);
    $this->actingAs($sales)->get(route('sales.customer-invoices.show', $invoice))
        ->assertInertia(fn ($page) => $page->where('printPreviewContext', 'trucking'));
    $this->actingAs($sales)->get(route('sales.customer-invoices.trucking-print-preview', $invoice))->assertOk();

    expect($invoice->status)->toBe('draft')
        ->and($invoice->created_by)->toBe($sales->id)
        ->and($invoice->total_amount)->toBe($customerPo->order_amount)
        ->and($invoice->currency)->toBe($customerPo->currency)
        ->and($invoice->purchaseOrders->modelKeys())->toBe([$customerPo->id])
        ->and($invoice->operationalReconciliations->modelKeys())->toBe([$reconciliation->id])
        ->and($deliveryNote->operationalSchedule()->is($schedule))->toBeTrue()
        ->and($schedule->quotation()->is($quotation))->toBeTrue()
        ->and($customerPo->quotations()->whereKey($quotation->id)->exists())->toBeTrue()
        ->and(OperationalSchedule::query()->where('quotation_id', $quotation->id)->count())->toBe(1)
        ->and(CustomerInvoice::query()->count())->toBe($invoiceBefore + 1)
        ->and(AuditLog::query()->where('action', 'customer_invoice.draft_created')->where('actor_id', $sales->id)->where('subject_id', $invoice->id)->whereJsonContains('new_values->operational_reconciliation_ids', $reconciliation->id)->exists())->toBeTrue();
});
