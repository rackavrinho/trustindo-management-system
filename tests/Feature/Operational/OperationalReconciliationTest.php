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
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Str;

beforeEach(fn () => $this->seed(RbacSeeder::class));

function phase3cOperationalActor(array $permissions, string $department = 'OPS'): User
{
    $dept = Department::query()->firstOrCreate(['code' => $department], ['name' => $department, 'is_active' => true]);
    $position = $dept->positions()->create(['name' => 'Phase 3C user', 'code' => 'P3C-'.Str::random(8), 'is_active' => true]);
    $actor = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'position_id' => $position->id]);
    $role = Role::query()->create(['name' => 'Phase 3C role', 'slug' => 'p3c_'.Str::lower(Str::random(10))]);
    $role->permissions()->sync(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
    $actor->roles()->attach($role->id);

    return $actor;
}

function phase3cOperationalFixture(User $actor, ?Customer $customer = null): array
{
    $customer ??= Customer::query()->create(['customer_code' => 'C3C-'.Str::upper(Str::random(6)), 'name' => 'Phase 3C Customer']);
    $unit = FleetUnit::query()->create(['unit_code' => 'U3C-'.Str::upper(Str::random(6)), 'license_plate' => 'B '.random_int(1000, 9999).' '.Str::upper(Str::random(3)), 'unit_name' => 'Test Unit', 'created_by' => $actor->id]);
    $schedule = OperationalSchedule::query()->create([
        'schedule_reference' => 'SCH3C-'.Str::upper(Str::random(8)), 'scheduled_at' => now(), 'customer_id' => $customer->id,
        'fleet_unit_id' => $unit->id, 'driver_name' => 'Driver', 'route_description' => 'Route', 'status' => 'draft', 'created_by' => $actor->id,
    ]);
    $note = DeliveryNote::query()->create([
        'delivery_uuid' => (string) Str::uuid(), 'operational_schedule_id' => $schedule->id, 'customer_id' => $customer->id,
        'delivery_date' => '2026-12-01', 'origin_address' => 'Origin', 'destination_address' => 'Destination', 'status' => 'recorded',
        'created_by' => $actor->id, 'customer_snapshot' => ['name' => $customer->name], 'po_snapshot' => null,
        'delivery_snapshot' => ['status' => 'recorded'],
    ]);

    return [$customer, $schedule, $note];
}

it('records manual operational reconciliation references and audits only document identifiers', function () {
    $permissions = ['operational_schedules.view', 'operational_delivery_notes.view', 'operational_reconciliations.view', 'operational_reconciliations.create'];
    $actor = phase3cOperationalActor($permissions);
    [$customer, $schedule, $note] = phase3cOperationalFixture($actor);
    $this->actingAs($actor)->post(route('operational.reconciliations.store'), ['delivery_note_ids' => [$note->id]])->assertRedirect();
    $reconciliation = OperationalReconciliation::query()->firstOrFail();
    $this->actingAs($actor)->post(route('operational.reconciliations.store'), ['delivery_note_ids' => [$note->id, $note->id]])->assertSessionHasErrors('delivery_note_ids.1');
    $this->actingAs($actor)->post(route('operational.reconciliations.store'), ['delivery_note_ids' => [$note->id]])->assertRedirect();
    expect($reconciliation->customer_id)->toBe($customer->id)
        ->and($reconciliation->deliveryNotes()->pluck('delivery_notes.id')->all())->toBe([$note->id])
        ->and($schedule->refresh()->status)->toBe('draft')
        ->and($note->refresh()->status)->toBe('recorded')
        ->and($note->operationalReconciliations()->count())->toBe(2)
        ->and(CustomerInvoice::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'operational_reconciliation.recorded')->whereJsonContains('new_values->delivery_note_ids', $note->id)->exists())->toBeTrue();
    $this->actingAs($actor)->get(route('operational.reconciliations.show', $reconciliation))->assertOk()
        ->assertInertia(fn ($page) => $page->where('reconciliation.delivery_notes.0.delivery_uuid', $note->delivery_uuid));
});

it('does not accept legacy Sales Customer Delivery Notes in the Operational reconciliation flow', function () {
    $actor = phase3cOperationalActor(['operational_schedules.view', 'operational_delivery_notes.view', 'operational_reconciliations.view', 'operational_reconciliations.create']);
    $customer = Customer::query()->create(['customer_code' => 'C3C-SALES', 'name' => 'Sales pathway customer']);
    $po = CustomerPurchaseOrder::query()->create([
        'customer_id' => $customer->id, 'external_po_number' => 'C3C-PO-001', 'po_date' => '2026-11-01',
        'received_at' => now(), 'currency' => 'IDR', 'order_amount' => 100, 'status' => 'recorded',
        'received_by' => $actor->id, 'customer_snapshot' => ['name' => $customer->name], 'po_snapshot' => ['external_po_number' => 'C3C-PO-001'],
    ]);
    $salesNote = DeliveryNote::query()->create([
        'delivery_uuid' => (string) Str::uuid(), 'customer_purchase_order_id' => $po->id, 'customer_id' => $customer->id,
        'delivery_date' => '2026-12-01', 'origin_address' => 'Origin', 'destination_address' => 'Destination', 'status' => 'recorded',
        'created_by' => $actor->id, 'customer_snapshot' => ['name' => $customer->name], 'po_snapshot' => ['external_po_number' => 'C3C-PO-001'],
        'delivery_snapshot' => ['status' => 'recorded'],
    ]);

    $this->actingAs($actor)->post(route('operational.reconciliations.store'), ['delivery_note_ids' => [$salesNote->id]])->assertForbidden();
    expect(OperationalReconciliation::query()->count())->toBe(0);
});

it('rejects missing permissions and mixed-customer operational delivery references', function () {
    $permissions = ['operational_schedules.view', 'operational_delivery_notes.view', 'operational_reconciliations.view', 'operational_reconciliations.create'];
    $actor = phase3cOperationalActor($permissions);
    [$customer, , $note] = phase3cOperationalFixture($actor);
    [, , $otherNote] = phase3cOperationalFixture($actor, Customer::query()->create(['customer_code' => 'C3C-OTHER', 'name' => 'Other customer']));
    $this->actingAs($actor)->post(route('operational.reconciliations.store'), ['delivery_note_ids' => [$note->id, $otherNote->id]])->assertSessionHasErrors('delivery_note_ids');
    $withoutExplicitPermission = phase3cOperationalActor(['operational_schedules.view', 'operational_delivery_notes.view']);
    $this->actingAs($withoutExplicitPermission)->get(route('operational.reconciliations.create'))->assertForbidden();
    expect(OperationalReconciliation::query()->count())->toBe(0)->and($customer->exists)->toBeTrue();
});
