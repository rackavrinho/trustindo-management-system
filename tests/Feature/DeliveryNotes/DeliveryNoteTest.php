<?php

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerPurchaseOrder;
use App\Models\DeliveryNote;
use App\Models\Department;
use App\Models\FleetUnit;
use App\Models\OperationalSchedule;
use App\Models\Permission;
use App\Models\Quotation;
use App\Models\Role;
use App\Models\ServiceCompletionRecord;
use App\Models\TruckingCalculation;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RbacSeeder::class);
});

function fulfillmentUser(array $permissions, string $departmentCode = 'SALES'): User
{
    $department = Department::query()->firstOrCreate(
        ['code' => $departmentCode],
        ['name' => $departmentCode === 'SALES' ? 'Sales & Marketing' : 'Operasional', 'is_active' => true]
    );
    $position = $department->positions()->create([
        'name' => 'Fulfillment Staff',
        'code' => 'F-'.substr(uniqid(), -10),
        'is_active' => true,
    ]);
    $user = User::factory()->create(['is_active' => true, 'position_id' => $position->id]);
    $businessRole = Role::query()->where('slug', 'user')->firstOrFail();
    $fixturePermissionSlugs = [
        ...deliveryPermissions(),
        ...serviceCompletionPermissions(),
        ...poViewPermissions(),
        ...operationalDeliveryPermissions(),
        'fleet_units.view',
    ];
    $businessRole->permissions()->detach(Permission::query()->whereIn('slug', $fixturePermissionSlugs)->pluck('id'));
    $user->roles()->attach($businessRole->id);
    $user->configureModuleAccess($departmentCode === 'OPS' ? ['operational'] : ['sales']);

    $role = Role::query()->create(['name' => 'Fulfillment Role', 'slug' => 'fulfillment_'.uniqid()]);
    $role->permissions()->sync(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
    $user->roles()->attach($role->id);

    return $user;
}

function fulfillmentCustomer(string $name = 'Delivery Customer'): Customer
{
    return Customer::query()->create(['name' => $name]);
}

function fulfillmentPo(Customer $customer, User $receiver): CustomerPurchaseOrder
{
    return CustomerPurchaseOrder::query()->create([
        'customer_id' => $customer->id,
        'external_po_number' => 'PO-FULFILL-001',
        'po_date' => '2026-11-01',
        'received_at' => '2026-11-02 10:00:00+07:00',
        'currency' => 'IDR',
        'order_amount' => '500000.00',
        'status' => 'recorded',
        'received_by' => $receiver->id,
        'customer_snapshot' => ['customer_id' => $customer->id, 'name' => $customer->name],
        'po_snapshot' => ['external_po_number' => 'PO-FULFILL-001'],
    ]);
}

function deliveryPermissions(): array
{
    return ['delivery_notes.view', 'delivery_notes.create'];
}

function serviceCompletionPermissions(): array
{
    return ['service_completions.view', 'service_completions.create'];
}

function poViewPermissions(): array
{
    return ['customer_pos.view', 'customers.view'];
}

function deliveryPayload(CustomerPurchaseOrder $po, Customer $customer, array $overrides = []): array
{
    return array_replace([
        'customer_purchase_order_id' => $po->id,
        'customer_id' => $customer->id,
        'delivery_date' => '2026-11-07',
        'origin_address' => 'Gudang Jakarta',
        'destination_address' => 'Alamat Tujuan, Bandung',
        'vehicle_details' => 'Truck B 1234 XYZ',
        'driver_name' => 'Budi',
        'recipient_name' => 'Sari',
        'notes' => 'Catatan pengiriman',
        'items' => [
            ['description' => 'Barang A', 'quantity' => '2.5000', 'unit' => 'dus'],
        ],
    ], $overrides);
}

function operationalDeliveryPermissions(): array
{
    return [
        'operational_schedules.view',
        'operational_delivery_notes.view',
        'operational_delivery_notes.create',
    ];
}

function operationalDeliveryQuotation(User $actor, Customer $customer): Quotation
{
    $calculation = TruckingCalculation::query()->create([
        'calculation_uuid' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'created_by' => $actor->id,
        'status' => 'calculated',
        'currency' => 'IDR',
        'vehicle_unit' => 'truck',
        'input_snapshot' => ['route' => 'Planned route'],
        'cost_breakdown_snapshot' => ['fuel' => 100],
        'result_snapshot' => ['selling_price' => 120],
        'total_capital' => 100,
        'markup_percent' => 20,
        'markup_amount' => 20,
        'selling_price' => 120,
    ]);
    $quotation = Quotation::query()->create([
        'quotation_uuid' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'trucking_calculation_id' => $calculation->id,
        'created_by' => $actor->id,
        'status' => 'draft',
        'currency' => 'IDR',
        'title' => 'Schedule source quotation',
        'customer_snapshot' => ['name' => $customer->name],
        'source_snapshot' => ['type' => 'trucking'],
        'price_snapshot' => ['currency' => 'IDR', 'total' => 120],
        'total_amount' => 120,
    ]);
    $quotation->forceFill(['status' => 'released', 'released_at' => now(), 'released_by' => $actor->id])->save();

    return $quotation->refresh();
}

function operationalDeliverySchedule(User $actor, Customer $customer, ?Quotation $quotation = null): OperationalSchedule
{
    $unit = FleetUnit::query()->create([
        'unit_code' => 'DN-'.strtoupper(Str::random(8)),
        'license_plate' => 'B 1234 XYZ',
        'unit_name' => 'Trucking Unit',
        'created_by' => $actor->id,
    ]);

    return OperationalSchedule::query()->create([
        'schedule_reference' => 'SCH-'.strtoupper((string) Str::uuid()),
        'scheduled_at' => '2026-12-01 08:00:00+07:00',
        'customer_id' => $customer->id,
        'quotation_id' => $quotation?->id,
        'fleet_unit_id' => $unit->id,
        'driver_name' => 'Planned Driver',
        'route_description' => 'Planned Origin → Planned Destination',
        'status' => 'draft',
        'created_by' => $actor->id,
    ]);
}

function operationalDeliveryPayload(OperationalSchedule $schedule, array $overrides = []): array
{
    return array_replace([
        'operational_schedule_id' => $schedule->id,
        'customer_id' => $schedule->customer_id,
        'delivery_date' => '2026-12-02',
        'origin_address' => 'Actual Origin',
        'destination_address' => 'Actual Destination',
        'vehicle_details' => 'B 9876 ACTUAL',
        'driver_name' => 'Actual Driver',
        'recipient_name' => 'Customer Recipient',
        'notes' => 'Actual delivery record',
    ], $overrides);
}

function serviceCompletionPayload(CustomerPurchaseOrder $po, Customer $customer, array $overrides = []): array
{
    return array_replace([
        'customer_purchase_order_id' => $po->id,
        'customer_id' => $customer->id,
        'completion_date' => '2026-11-08',
        'service_description' => 'Instalasi dan konfigurasi perangkat',
        'work_location' => 'Kantor Customer',
        'recipient_name' => 'Sari',
        'notes' => 'Pekerjaan dicatat selesai.',
    ], $overrides);
}

it('records a goods delivery with customer, PO and item snapshots and audit', function () {
    $permissions = array_merge(deliveryPermissions(), poViewPermissions());
    $actor = fulfillmentUser($permissions);
    $customer = fulfillmentCustomer();
    $po = fulfillmentPo($customer, $actor);

    $this->actingAs($actor)->post(route('sales.delivery-notes.store'), deliveryPayload($po, $customer))
        ->assertRedirect();

    $delivery = DeliveryNote::query()->firstOrFail()->load('items');
    expect($delivery->status)->toBe('recorded')
        ->and($delivery->customer_id)->toBe($customer->id)
        ->and($delivery->customer_purchase_order_id)->toBe($po->id)
        ->and($delivery->items)->toHaveCount(1)
        ->and($delivery->items[0]->quantity)->toBe('2.5000')
        ->and($delivery->po_snapshot['external_po_number'])->toBe('PO-FULFILL-001')
        ->and($delivery->delivery_snapshot['items'][0]['description'])->toBe('Barang A')
        ->and(AuditLog::query()->where('action', 'delivery_note.recorded')->count())->toBe(1);
});

it('rejects a Customer that does not match the PO', function () {
    $actor = fulfillmentUser(array_merge(deliveryPermissions(), poViewPermissions()));
    $poCustomer = fulfillmentCustomer('PO Customer');
    $differentCustomer = fulfillmentCustomer('Different Customer');
    $po = fulfillmentPo($poCustomer, $actor);

    $this->actingAs($actor)->post(route('sales.delivery-notes.store'), deliveryPayload($po, $differentCustomer))
        ->assertSessionHasErrors('customer_id');
    expect(DeliveryNote::query()->count())->toBe(0);
});

it('denies an actor without delivery permission and denies access to another user PO', function () {
    $ownerPermissions = array_merge(deliveryPermissions(), poViewPermissions());
    $owner = fulfillmentUser($ownerPermissions);
    $other = fulfillmentUser($ownerPermissions);
    $customer = fulfillmentCustomer('Scoped Delivery Customer');
    $po = fulfillmentPo($customer, $owner);

    $this->actingAs($other)->post(route('sales.delivery-notes.store'), deliveryPayload($po, $customer))->assertForbidden();
    $withoutPermission = fulfillmentUser(poViewPermissions());
    $this->actingAs($withoutPermission)->get(route('sales.delivery-notes.index'))->assertForbidden();
});

it('allows multiple delivery note records for one PO without calculating remaining quantities', function () {
    $actor = fulfillmentUser(array_merge(deliveryPermissions(), poViewPermissions()));
    $customer = fulfillmentCustomer('Multiple Shipment Customer');
    $po = fulfillmentPo($customer, $actor);

    $this->actingAs($actor)->post(route('sales.delivery-notes.store'), deliveryPayload($po, $customer))->assertRedirect();
    $this->actingAs($actor)->post(route('sales.delivery-notes.store'), deliveryPayload($po, $customer, [
        'delivery_date' => '2026-11-09',
        'items' => [['description' => 'Barang A - pengiriman berikutnya', 'quantity' => '1.0000', 'unit' => 'dus']],
    ]))->assertRedirect();

    expect(DeliveryNote::query()->where('customer_purchase_order_id', $po->id)->count())->toBe(2);
});

it('keeps the delivery snapshot stable when Customer and PO data later change', function () {
    $actor = fulfillmentUser(array_merge(deliveryPermissions(), poViewPermissions()));
    $customer = fulfillmentCustomer('Historical Delivery Customer');
    $po = fulfillmentPo($customer, $actor);
    $this->actingAs($actor)->post(route('sales.delivery-notes.store'), deliveryPayload($po, $customer));
    $delivery = DeliveryNote::query()->firstOrFail();

    $customer->update(['name' => 'Customer Renamed']);
    $po->update(['external_po_number' => 'PO-REVISED']);
    $delivery->refresh();

    expect($delivery->customer_snapshot['name'])->toBe('Historical Delivery Customer')
        ->and($delivery->po_snapshot['external_po_number'])->toBe('PO-FULFILL-001')
        ->and($delivery->delivery_snapshot['destination_address'])->toBe('Alamat Tujuan, Bandung');
});

it('records service completion separately without delivery item fields', function () {
    $permissions = array_merge(serviceCompletionPermissions(), poViewPermissions());
    $actor = fulfillmentUser($permissions);
    $customer = fulfillmentCustomer('Service Customer');
    $po = fulfillmentPo($customer, $actor);

    $this->actingAs($actor)->post(route('sales.service-completions.store'), serviceCompletionPayload($po, $customer))
        ->assertRedirect();
    $record = ServiceCompletionRecord::query()->firstOrFail();

    expect($record->status)->toBe('recorded')
        ->and($record->service_description)->toBe('Instalasi dan konfigurasi perangkat')
        ->and($record->po_snapshot['external_po_number'])->toBe('PO-FULFILL-001')
        ->and(AuditLog::query()->where('action', 'service_completion.recorded')->count())->toBe(1);
});

it('rejects a service completion Customer mismatch and denies missing permission', function () {
    $actor = fulfillmentUser(array_merge(serviceCompletionPermissions(), poViewPermissions()));
    $poCustomer = fulfillmentCustomer('Service PO Customer');
    $differentCustomer = fulfillmentCustomer('Service Other Customer');
    $po = fulfillmentPo($poCustomer, $actor);

    $this->actingAs($actor)->post(route('sales.service-completions.store'), serviceCompletionPayload($po, $differentCustomer))
        ->assertSessionHasErrors('customer_id');
    $withoutPermission = fulfillmentUser(poViewPermissions());
    $this->actingAs($withoutPermission)->get(route('sales.service-completions.index'))->assertForbidden();
    expect(ServiceCompletionRecord::query()->count())->toBe(0);
});

it('does not grant OPS access automatically, even if a delivery permission is manually attached', function () {
    $ops = fulfillmentUser(array_merge(deliveryPermissions(), poViewPermissions()), 'OPS');
    $customer = fulfillmentCustomer('OPS Scoped Customer');
    $po = fulfillmentPo($customer, $ops);

    $this->actingAs($ops)->get(route('sales.delivery-notes.index'))->assertForbidden();
    $this->actingAs($ops)->post(route('sales.delivery-notes.store'), deliveryPayload($po, $customer))->assertForbidden();
});

it('requires explicit delivery and PO permissions for Super Admin', function () {
    $owner = fulfillmentUser(array_merge(deliveryPermissions(), poViewPermissions()));
    $customer = fulfillmentCustomer('Admin Delivery Customer');
    $po = fulfillmentPo($customer, $owner);
    $admin = User::factory()->create(['is_active' => true]);
    $adminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();
    $admin->roles()->attach($adminRole->id);
    $adminRole->permissions()->detach(Permission::query()->where('slug', 'delivery_notes.create')->value('id'));

    $this->actingAs($admin)->post(route('sales.delivery-notes.store'), deliveryPayload($po, $customer))->assertForbidden();
    $adminRole->permissions()->syncWithoutDetaching(
        Permission::query()->whereIn('slug', ['delivery_notes.create', 'customer_pos.view'])->pluck('id')
    );
    $this->actingAs($admin)->post(route('sales.delivery-notes.store'), deliveryPayload($po, $customer))->assertRedirect();
});

it('supports delivery list search and detail', function () {
    $actor = fulfillmentUser(array_merge(deliveryPermissions(), poViewPermissions()));
    $customer = fulfillmentCustomer('Search Delivery Customer');
    $po = fulfillmentPo($customer, $actor);
    $this->actingAs($actor)->post(route('sales.delivery-notes.store'), deliveryPayload($po, $customer));
    $delivery = DeliveryNote::query()->firstOrFail();

    $this->actingAs($actor)->get(route('sales.delivery-notes.index', ['search' => 'Search Delivery']))
        ->assertOk()->assertInertia(fn ($page) => $page->has('deliveryNotes.data', 1));
    $this->actingAs($actor)->get(route('sales.delivery-notes.show', $delivery))
        ->assertOk()->assertInertia(fn ($page) => $page->where('deliveryNote.status', 'recorded')
        ->where('deliveryNote.items.0.quantity', '2.5000'));
});

it('supports service completion list and detail endpoints', function () {
    $actor = fulfillmentUser(array_merge(serviceCompletionPermissions(), poViewPermissions()));
    $customer = fulfillmentCustomer('Service Detail Customer');
    $po = fulfillmentPo($customer, $actor);
    $this->actingAs($actor)->post(route('sales.service-completions.store'), serviceCompletionPayload($po, $customer));
    $record = ServiceCompletionRecord::query()->firstOrFail();

    $this->actingAs($actor)->get(route('sales.service-completions.index', ['search' => 'Instalasi']))
        ->assertOk()->assertInertia(fn ($page) => $page->has('serviceCompletions.data', 1));
    $this->actingAs($actor)->get(route('sales.service-completions.show', $record))
        ->assertOk()->assertInertia(fn ($page) => $page->where('serviceCompletion.status', 'recorded')
        ->where('serviceCompletion.service_description', 'Instalasi dan konfigurasi perangkat'));
});

it('records multiple Operational Customer Delivery Notes against a Schedule without PO or implicit lifecycle changes', function () {
    $actor = fulfillmentUser(operationalDeliveryPermissions(), 'OPS');
    $customer = fulfillmentCustomer('Operational Trucking Customer');
    $quotation = operationalDeliveryQuotation($actor, $customer);
    $schedule = operationalDeliverySchedule($actor, $customer, $quotation);
    $quotationSnapshot = $quotation->only(['status', 'total_amount', 'currency', 'source_snapshot', 'price_snapshot']);

    expect(DeliveryNote::query()->count())->toBe(0);
    $this->actingAs($actor)->get(route('operational.delivery-notes.create', ['schedule' => $schedule->id]))
        ->assertOk()->assertInertia(fn ($page) => $page->component('operational/delivery-notes/create')
        ->where('selectedScheduleId', $schedule->id)
        ->where('schedules.0.id', $schedule->id));

    foreach ([1, 2] as $trip) {
        $this->actingAs($actor)->post(route('operational.delivery-notes.store'), operationalDeliveryPayload($schedule, [
            'delivery_date' => $trip === 1 ? '2026-12-02' : '2026-12-03',
            'notes' => 'Trip '.$trip,
        ]))->assertRedirect();
    }

    $notes = DeliveryNote::query()->where('operational_schedule_id', $schedule->id)->get();
    expect($notes)->toHaveCount(2)
        ->and($notes->every(fn (DeliveryNote $note): bool => $note->customer_purchase_order_id === null && $note->po_snapshot === null))->toBeTrue()
        ->and($notes->first()->driver_name)->toBe('Actual Driver')
        ->and($notes->first()->vehicle_details)->toBe('B 9876 ACTUAL')
        ->and($notes->first()->delivery_date->toDateString())->toBe('2026-12-02')
        ->and($notes->first()->items)->toBeEmpty()
        ->and($schedule->refresh()->status)->toBe('draft')
        ->and($schedule->deliveryNotes()->count())->toBe(2)
        ->and($quotation->refresh()->only(array_keys($quotationSnapshot)))->toBe($quotationSnapshot)
        ->and(DB::table('customer_purchase_orders')->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'delivery_note.recorded')->count())->toBe(2)
        ->and(AuditLog::query()->where('action', 'delivery_note.recorded')->whereJsonContains('new_values->operational_schedule_id', $schedule->id)->count())->toBe(2);

    $this->actingAs($actor)->get(route('operational.delivery-notes.show', $notes->first()))
        ->assertOk()->assertInertia(fn ($page) => $page->component('operational/delivery-notes/show')
        ->where('deliveryNote.schedule.id', $schedule->id)
        ->where('deliveryNote.schedule.schedule_reference', $schedule->schedule_reference)
        ->where('deliveryNote.customer.name', $customer->name));
});

it('rejects inaccessible or Customer-mismatched Operational Schedule references', function () {
    $actor = fulfillmentUser(operationalDeliveryPermissions(), 'OPS');
    $customer = fulfillmentCustomer('Operational Scope Customer');
    $schedule = operationalDeliverySchedule($actor, $customer);
    $otherCustomer = fulfillmentCustomer('Other Operational Customer');
    $payload = operationalDeliveryPayload($schedule);

    $this->actingAs($actor)->post(route('operational.delivery-notes.store'), array_replace($payload, [
        'operational_schedule_id' => 999999,
    ]))->assertSessionHasErrors('operational_schedule_id');
    $this->actingAs($actor)->post(route('operational.delivery-notes.store'), array_replace($payload, [
        'customer_id' => $otherCustomer->id,
    ]))->assertSessionHasErrors('customer_id');

    $sales = fulfillmentUser(operationalDeliveryPermissions(), 'SALES');
    $this->actingAs($sales)->get(route('operational.delivery-notes.create'))->assertForbidden();
    $this->actingAs($sales)->post(route('operational.delivery-notes.store'), $payload)->assertForbidden();
    expect(DeliveryNote::query()->count())->toBe(0);
});

it('requires explicit Operational view and create grants and keeps Sales note access separate', function () {
    $customer = fulfillmentCustomer('Operational Authorization Customer');
    $actor = fulfillmentUser(operationalDeliveryPermissions(), 'OPS');
    $schedule = operationalDeliverySchedule($actor, $customer);

    $withoutNotePermission = fulfillmentUser(['operational_schedules.view'], 'OPS');
    $this->actingAs($withoutNotePermission)->get(route('operational.delivery-notes.create'))->assertForbidden();
    $this->actingAs($withoutNotePermission)->post(route('operational.delivery-notes.store'), operationalDeliveryPayload($schedule))->assertForbidden();

    $withoutSchedulePermission = fulfillmentUser(['operational_delivery_notes.view', 'operational_delivery_notes.create'], 'OPS');
    $this->actingAs($withoutSchedulePermission)->get(route('operational.delivery-notes.create'))->assertForbidden();

    $this->actingAs($actor)->post(route('operational.delivery-notes.store'), operationalDeliveryPayload($schedule))->assertRedirect();
    $note = DeliveryNote::query()->firstOrFail();
    $sales = fulfillmentUser(array_merge(deliveryPermissions(), poViewPermissions()), 'SALES');
    $this->actingAs($sales)->get(route('sales.delivery-notes.show', $note))->assertForbidden();
    $noView = fulfillmentUser(['operational_schedules.view', 'operational_delivery_notes.create'], 'OPS');
    $this->actingAs($noView)->get(route('operational.delivery-notes.show', $note))->assertForbidden();

    $admin = User::factory()->create(['is_active' => true]);
    $adminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();
    $admin->roles()->attach($adminRole->id);
    $adminRole->permissions()->detach(Permission::query()->where('slug', 'operational_delivery_notes.create')->value('id'));
    $this->actingAs($admin)->get(route('operational.delivery-notes.create'))->assertForbidden();
    $adminRole->permissions()->syncWithoutDetaching(Permission::query()->whereIn('slug', [
        'operational_schedules.view',
        'operational_delivery_notes.view',
        'operational_delivery_notes.create',
    ])->pluck('id'));
    $this->actingAs($admin)->post(route('operational.delivery-notes.store'), operationalDeliveryPayload($schedule))->assertRedirect();
});

it('shows Schedule-linked Delivery Notes only in authorized Operational Schedule detail', function () {
    $actor = fulfillmentUser(operationalDeliveryPermissions(), 'OPS');
    $customer = fulfillmentCustomer('Schedule Delivery Link Customer');
    $schedule = operationalDeliverySchedule($actor, $customer);
    $this->actingAs($actor)->post(route('operational.delivery-notes.store'), operationalDeliveryPayload($schedule))->assertRedirect();
    $note = DeliveryNote::query()->firstOrFail();

    $this->actingAs($actor)->get(route('operational.schedules.show', $schedule))
        ->assertOk()->assertInertia(fn ($page) => $page->where('schedule.deliveryNotes.0.delivery_uuid', $note->delivery_uuid)
        ->where('schedule.canViewDeliveryNotes', true)
        ->where('schedule.canCreateDeliveryNote', true));
});
