<?php

use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\CustomerPurchaseOrder;
use App\Models\DeliveryNote;
use App\Models\Department;
use App\Models\FleetUnit;
use App\Models\OperationalSchedule;
use App\Models\Quotation;
use App\Models\Role;
use App\Models\ServiceCompletionRecord;
use App\Models\TradingCalculation;
use App\Models\TruckingCalculation;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RbacSeeder::class);
});

function salesWorkflowAdmin(): User
{
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $user->roles()->attach(Role::query()->where('slug', 'super_admin')->value('id'));

    return $user;
}

function salesWorkflowOperations(): User
{
    $department = Department::query()->firstOrCreate(['code' => 'OPS'], ['name' => 'Operasional', 'is_active' => true]);
    $position = $department->positions()->create(['name' => 'Workflow OPS', 'code' => 'SW-OPS-'.Str::upper(Str::random(6)), 'is_active' => true]);
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'position_id' => $position->id]);
    $user->roles()->attach(Role::query()->where('slug', 'user')->value('id'));
    $user->configureModuleAccess(['operational']);

    return $user;
}

function salesWorkflowCustomer(User $actor, string $name): Customer
{
    test()->actingAs($actor)->post(route('sales.customers.store'), ['name' => $name])->assertRedirect();

    return Customer::query()->where('name', $name)->firstOrFail();
}

function salesWorkflowQuotation(User $actor, Customer $customer, string $type, int $sourceId): Quotation
{
    $payload = [
        'source_type' => $type,
        'source_id' => $sourceId,
        'customer_id' => $customer->id,
        'title' => "Workflow {$type}",
    ];
    if (config('business_data_lifecycle.quotation_department_ownership_enabled')) {
        $sourceModel = $type === 'trucking' ? TruckingCalculation::class : TradingCalculation::class;
        $payload['department_id'] = $sourceModel::query()->findOrFail($sourceId)->department_id;
    }

    test()->actingAs($actor)->post(route('sales.quotations.store'), $payload)->assertRedirect();
    $quotation = Quotation::query()->latest('id')->firstOrFail();
    test()->actingAs($actor)->post(route('sales.quotations.release', $quotation))
        ->assertRedirect()->assertSessionHasNoErrors();

    return $quotation->fresh();
}

function salesWorkflowPurchaseOrder(User $actor, Customer $customer, Quotation $quotation, string $number, string $amount): CustomerPurchaseOrder
{
    test()->actingAs($actor)->post(route('sales.customer-pos.store'), [
        'customer_id' => $customer->id,
        'external_po_number' => $number,
        'po_date' => '2026-11-14',
        'received_at' => '2026-11-15 10:30:00+07:00',
        'currency' => 'IDR',
        'order_amount' => $amount,
        'quotation_ids' => [$quotation->id],
    ])->assertRedirect()->assertSessionHasNoErrors();

    return CustomerPurchaseOrder::query()->latest('id')->firstOrFail();
}

it('connects Customer, Trucking, Quotation, PO, Delivery Note and Invoice Draft snapshots', function () {
    $actor = salesWorkflowAdmin();
    $customer = salesWorkflowCustomer($actor, 'Workflow Trucking Customer');

    $truckingInput = [
        'customer_id' => $customer->id,
        'vehicle_unit' => 'CDD 6 Roda',
        'pickup' => ['name' => 'Gudang Jakarta'],
        'destinations' => [['name' => 'Tujuan Bandung', 'distance_km' => '150.5']],
        'toll_cost' => '25000.00',
        'costs' => [['code' => 'fuel', 'label' => 'BBM', 'amount' => '100000.00']],
    ];
    if (config('business_data_lifecycle.quotation_department_ownership_enabled')) {
        $truckingInput['department_id'] = Department::query()->firstOrCreate(
            ['code' => 'SALES'],
            ['name' => 'Sales & Marketing', 'is_active' => true],
        )->id;
    }
    $this->actingAs($actor)->post(route('sales.trucking.store'), $truckingInput)->assertRedirect();
    $calculation = TruckingCalculation::query()->latest('id')->firstOrFail();
    $quotation = salesWorkflowQuotation($actor, $customer, 'trucking', $calculation->id);
    $this->actingAs($actor)->post(route('sales.quotations.release', $quotation))->assertRedirect();
    $quotation->refresh();
    $purchaseOrder = salesWorkflowPurchaseOrder($actor, $customer, $quotation, 'WF-TRUCK-PO-001', $quotation->total_amount);

    $operations = salesWorkflowOperations();
    $unit = FleetUnit::query()->create(['unit_code' => 'SW-'.Str::upper(Str::random(6)), 'license_plate' => 'B 1234 XYZ', 'unit_name' => 'Workflow truck', 'created_by' => $operations->id]);
    $this->actingAs($operations)->post(route('operational.schedules.store'), [
        'scheduled_at' => '2026-11-15T03:00:00.000Z', 'customer_id' => $customer->id, 'quotation_id' => $quotation->id,
        'fleet_unit_id' => $unit->id, 'driver_name' => 'Driver Test', 'route_description' => 'Gudang Jakarta - Tujuan Bandung',
    ])->assertRedirect()->assertSessionHasNoErrors();
    $schedule = OperationalSchedule::query()->where('created_by', $operations->id)->firstOrFail();
    $this->actingAs($operations)->post(route('operational.delivery-notes.store'), [
        'operational_schedule_id' => $schedule->id, 'customer_id' => $customer->id, 'delivery_date' => '2026-11-15',
        'origin_address' => 'Gudang Jakarta', 'destination_address' => 'Tujuan Bandung', 'vehicle_details' => 'CDD 6 Roda',
        'driver_name' => 'Driver Test', 'notes' => 'Recorded workflow evidence',
    ])->assertRedirect();
    $delivery = DeliveryNote::query()->where('operational_schedule_id', $schedule->id)->firstOrFail();

    $this->actingAs($actor)->post(route('sales.customer-invoices.store'), [
        'customer_purchase_order_id' => $purchaseOrder->id,
        'customer_id' => $customer->id,
        'draft_date' => '2026-11-15',
        'currency' => 'IDR',
    ])->assertRedirect();
    $invoice = CustomerInvoice::query()->with('purchaseOrders')->latest('id')->firstOrFail();

    expect($quotation->customer_id)->toBe($customer->id)
        ->and($quotation->total_amount)->toBe($calculation->selling_price)
        ->and($purchaseOrder->customer_id)->toBe($customer->id)
        ->and($purchaseOrder->quotations()->whereKey($quotation->id)->exists())->toBeTrue()
        ->and($delivery->customer_id)->toBe($customer->id)
        ->and($delivery->operational_schedule_id)->toBe($schedule->id)
        ->and($schedule->quotation_id)->toBe($quotation->id)
        ->and($purchaseOrder->quotations()->whereKey($schedule->quotation_id)->exists())->toBeTrue()
        ->and($delivery->status)->toBe('recorded')
        ->and($invoice->customer_id)->toBe($customer->id)
        ->and($invoice->total_amount)->toBe($purchaseOrder->order_amount)
        ->and($invoice->currency)->toBe($purchaseOrder->currency)
        ->and($invoice->status)->toBe('draft')
        ->and($invoice->purchaseOrders->first()->pivot->purchase_order_snapshot['order_amount_reference'])->toBe($purchaseOrder->order_amount);
});

it('connects Customer, Trading, Quotation, PO, Service Completion and Invoice Draft snapshots', function () {
    $actor = salesWorkflowAdmin();
    $customer = salesWorkflowCustomer($actor, 'Workflow Trading Customer');

    $tradingInput = [
        'customer_id' => $customer->id,
        'transaction_name' => 'Jasa instalasi',
        'items' => [['name' => 'Layanan', 'quantity' => '1.0000', 'unit' => 'job', 'capital_price' => '400000.00']],
    ];
    if (config('business_data_lifecycle.quotation_department_ownership_enabled')) {
        $tradingInput['department_id'] = Department::query()->firstOrCreate(
            ['code' => 'SALES'],
            ['name' => 'Sales & Marketing', 'is_active' => true],
        )->id;
    }
    $this->actingAs($actor)->post(route('sales.trading.store'), $tradingInput)->assertRedirect();
    $calculation = TradingCalculation::query()->latest('id')->firstOrFail();
    $quotation = salesWorkflowQuotation($actor, $customer, 'trading', $calculation->id);
    $purchaseOrder = salesWorkflowPurchaseOrder($actor, $customer, $quotation, 'WF-TRADE-PO-001', $quotation->total_amount);

    $this->actingAs($actor)->post(route('sales.service-completions.store'), [
        'customer_purchase_order_id' => $purchaseOrder->id,
        'customer_id' => $customer->id,
        'completion_date' => '2026-11-15',
        'service_description' => 'Instalasi dan konfigurasi',
        'work_location' => 'Lokasi Customer',
    ])->assertRedirect();
    $completion = ServiceCompletionRecord::query()->latest('id')->firstOrFail();

    $this->actingAs($actor)->post(route('sales.delivery-notes.store'), [
        'customer_purchase_order_id' => $purchaseOrder->id,
        'customer_id' => $customer->id,
        'delivery_date' => '2026-11-15',
        'origin_address' => 'Gudang Jakarta',
        'destination_address' => 'Lokasi Customer',
        'items' => [['description' => 'Pekerjaan selesai', 'quantity' => '1.0000', 'unit' => 'job']],
    ])->assertRedirect();
    $delivery = DeliveryNote::query()->where('customer_purchase_order_id', $purchaseOrder->id)->firstOrFail();

    $this->actingAs($actor)->post(route('sales.customer-invoices.store'), [
        'customer_purchase_order_id' => $purchaseOrder->id,
        'customer_id' => $customer->id,
        'draft_date' => '2026-11-15',
        'currency' => 'IDR',
    ])->assertRedirect();
    $invoice = CustomerInvoice::query()->with('purchaseOrders')->latest('id')->firstOrFail();

    expect($quotation->customer_id)->toBe($customer->id)
        ->and($quotation->total_amount)->toBe($calculation->selling_price)
        ->and($purchaseOrder->customer_id)->toBe($customer->id)
        ->and($purchaseOrder->quotations()->whereKey($quotation->id)->exists())->toBeTrue()
        ->and($completion->customer_id)->toBe($customer->id)
        ->and($completion->customer_purchase_order_id)->toBe($purchaseOrder->id)
        ->and($completion->status)->toBe('recorded')
        ->and($delivery->status)->toBe('recorded')
        ->and($invoice->customer_id)->toBe($customer->id)
        ->and($invoice->total_amount)->toBe($purchaseOrder->order_amount)
        ->and($invoice->currency)->toBe($purchaseOrder->currency)
        ->and($invoice->status)->toBe('draft')
        ->and($invoice->purchaseOrders->first()->pivot->purchase_order_snapshot['order_amount_reference'])->toBe($purchaseOrder->order_amount);
});
