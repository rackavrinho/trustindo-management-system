<?php

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Department;
use App\Models\FleetUnit;
use App\Models\OperationalSchedule;
use App\Models\Permission;
use App\Models\Quotation;
use App\Models\Role;
use App\Models\TruckingCalculation;
use App\Models\User;
use App\Services\OperationalScheduleAuthorization;
use Database\Seeders\RbacSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RbacSeeder::class);
});

function operationalScheduleActor(array $permissions, string $department = 'OPS', bool $superAdmin = false): User
{
    $dept = Department::query()->firstOrCreate(['code' => $department], ['name' => $department, 'is_active' => true]);
    $position = $dept->positions()->create(['name' => 'Schedule test user', 'code' => 'SCH-'.Str::random(8), 'is_active' => true]);
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'position_id' => $position->id]);
    $role = $superAdmin
        ? Role::query()->where('slug', 'super_admin')->firstOrFail()
        : Role::query()->create(['name' => 'Schedule role '.Str::random(5), 'slug' => 'schedule_'.Str::lower(Str::random(12))]);
    $role->permissions()->syncWithoutDetaching(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
    $user->roles()->attach($role->id);

    return $user;
}

function operationalSchedulePermissions(): array
{
    return ['operational_schedules.view', 'operational_schedules.create', 'fleet_units.view'];
}

function operationalScheduleCustomer(string $name = 'PT Schedule Customer'): Customer
{
    $id = DB::table('customers')->insertGetId([
        'customer_code' => 'CUS-'.Str::upper(Str::random(8)),
        'name' => $name,
        'notes' => 'Confidential note not needed by scheduling',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return Customer::query()->findOrFail($id);
}

function operationalScheduleUnit(User $creator, string $code = 'OPS-SCHED-UNIT-01'): FleetUnit
{
    return FleetUnit::query()->create([
        'unit_code' => $code,
        'license_plate' => 'B '.random_int(1000, 9999).' QWE',
        'unit_name' => 'Unit Schedule Test',
        'created_by' => $creator->id,
    ]);
}

function operationalSchedulePayload(Customer $customer, FleetUnit $unit, array $overrides = []): array
{
    return array_replace([
        'scheduled_at' => '2026-11-15T03:30:00.000Z',
        'customer_id' => $customer->id,
        'fleet_unit_id' => $unit->id,
        'driver_name' => 'Budi Santoso',
        'route_description' => 'Gudang Karawang → Customer Bandung',
    ], $overrides);
}

function operationalScheduleTruckingQuotation(User $creator, Customer $customer, string $status = 'released'): Quotation
{
    $calculationAttributes = [
        'calculation_uuid' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'created_by' => $creator->id,
        'status' => 'calculated',
        'currency' => 'IDR',
        'vehicle_unit' => 'truck',
        'input_snapshot' => ['route' => 'A-B'],
        'cost_breakdown_snapshot' => ['fuel' => 100],
        'result_snapshot' => ['selling_price' => 120],
        'total_capital' => 100,
        'markup_percent' => 20,
        'markup_amount' => 20,
        'selling_price' => 120,
    ];
    if (config('business_data_lifecycle.quotation_department_ownership_enabled')) {
        $calculationAttributes['department_id'] = $creator->position?->department_id;
    }
    $calculation = TruckingCalculation::query()->create($calculationAttributes);
    $quotationAttributes = [
        'quotation_uuid' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'trucking_calculation_id' => $calculation->id,
        'created_by' => $creator->id,
        'status' => 'draft',
        'currency' => 'IDR',
        'title' => 'Trucking reference test',
        'customer_snapshot' => ['name' => $customer->name],
        'source_snapshot' => ['type' => 'trucking', 'price' => 100],
        'price_snapshot' => ['currency' => 'IDR', 'total' => 120],
        'total_amount' => 120,
    ];
    if (config('business_data_lifecycle.quotation_department_ownership_enabled')) {
        $quotationAttributes['department_id'] = $creator->position?->department_id;
    }
    $quotation = Quotation::query()->create($quotationAttributes);
    if ($status === 'released') {
        $quotation->forceFill(['status' => 'released', 'released_at' => now(), 'released_by' => $creator->id])->save();
    }

    return $quotation->refresh();
}

function operationalScheduleTradingQuotation(User $creator, Customer $customer): Quotation
{
    $calculationId = DB::table('trading_calculations')->insertGetId([
        'calculation_uuid' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'created_by' => $creator->id,
        'transaction_name' => 'Trading reference test',
        'status' => 'calculated',
        'currency' => 'IDR',
        'input_snapshot' => json_encode([]),
        'items_snapshot' => json_encode([]),
        'costs_snapshot' => json_encode([]),
        'result_snapshot' => json_encode([]),
        'total_capital' => 100,
        'markup_percent' => 20,
        'markup_amount' => 20,
        'selling_price' => 120,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return Quotation::query()->create([
        'quotation_uuid' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'trading_calculation_id' => $calculationId,
        'created_by' => $creator->id,
        'status' => 'released',
        'currency' => 'IDR',
        'title' => 'Trading reference test',
        'customer_snapshot' => ['name' => $customer->name],
        'source_snapshot' => ['type' => 'trading'],
        'price_snapshot' => ['currency' => 'IDR', 'total' => 120],
        'total_amount' => 120,
    ]);
}

it('allows an OPS scoped user to reference a released owned Trucking Quotation without granting Sales record access', function () {
    config(['business_data_lifecycle.quotation_department_ownership_enabled' => true]);
    $sales = Department::query()->firstOrCreate(['code' => 'SALES'], ['name' => 'Sales & Marketing', 'is_active' => true]);
    $salesOwner = operationalScheduleActor(['trucking_calculations.view', 'trucking_calculations.create'], 'SALES');
    $opsUser = operationalScheduleActor([
        ...operationalSchedulePermissions(),
        'operational_schedules.quotation_reference',
    ]);
    $customer = operationalScheduleCustomer('Cross Department Customer');
    $quotation = operationalScheduleTruckingQuotation($salesOwner, $customer, 'released');
    expect((int) $quotation->department_id)->toBe((int) $sales->id)
        ->and((int) $quotation->truckingCalculation->department_id)->toBe((int) $sales->id);
    $draftQuotation = operationalScheduleTruckingQuotation($salesOwner, $customer, 'draft');
    $deletedQuotation = operationalScheduleTruckingQuotation($salesOwner, $customer, 'released');
    $deletedQuotation->delete();
    $referenceAuthorization = app(OperationalScheduleAuthorization::class);
    expect($referenceAuthorization->quotationReferenceQuery($opsUser)->whereKey($draftQuotation->id)->exists())->toBeFalse()
        ->and($referenceAuthorization->quotationReferenceQuery($opsUser)->whereKey($deletedQuotation->id)->exists())->toBeFalse()
        ->and($referenceAuthorization->quotationReferenceQuery($opsUser)->whereKey($quotation->id)->exists())->toBeTrue();

    $this->actingAs($opsUser)->get(route('operational.schedules.create'))
        ->assertOk()->assertInertia(fn ($page) => $page
        ->has('quotations', 1)
        ->where('quotations.0.id', $quotation->id)
        ->missing('quotations.0.total_amount')
        ->missing('quotations.0.price_snapshot')
        ->missing('quotations.0.cost_breakdown_snapshot'));
    $this->actingAs($opsUser)->get(route('sales.quotations.show', $quotation))->assertForbidden();
    $this->actingAs($opsUser)->get(route('sales.trucking.show', $quotation->trucking_calculation_id))->assertForbidden();

    $otherCustomer = operationalScheduleCustomer('Different Customer');
    $unit = operationalScheduleUnit($opsUser, 'OPS-CROSS-REF-01');
    $this->actingAs($opsUser)->post(route('operational.schedules.store'), operationalSchedulePayload($customer, $unit, [
        'quotation_id' => $quotation->id,
    ]))->assertRedirect();
    expect(OperationalSchedule::query()->where('quotation_id', $quotation->id)->exists())->toBeTrue();

    $this->actingAs($opsUser)->post(route('operational.schedules.store'), operationalSchedulePayload($otherCustomer, $unit, [
        'quotation_id' => $quotation->id,
    ]))->assertSessionHasErrors('quotation_id');
});

it('creates a shared draft schedule linked to existing Customer and Unit with minimal audit', function () {
    $actor = operationalScheduleActor(operationalSchedulePermissions());
    $customer = operationalScheduleCustomer();
    $unit = operationalScheduleUnit($actor);

    $this->actingAs($actor)->post(route('operational.schedules.store'), operationalSchedulePayload($customer, $unit, [
        'status' => 'completed',
    ]))->assertRedirect();

    $schedule = OperationalSchedule::query()->firstOrFail();
    $audit = AuditLog::query()->where('action', 'operational_schedule.created')->firstOrFail();
    expect($schedule->status)->toBe('draft')
        ->and($schedule->schedule_reference)->toMatch('/\ASCH-[0-9A-F-]{36}\z/')
        ->and($schedule->customer_id)->toBe($customer->id)
        ->and($schedule->quotation_id)->toBeNull()
        ->and($schedule->fleet_unit_id)->toBe($unit->id)
        ->and($schedule->created_by)->toBe($actor->id)
        ->and($schedule->scheduled_at->utc()->format('Y-m-d H:i:s'))->toBe('2026-11-15 03:30:00')
        ->and($audit->actor_id)->toBe($actor->id)
        ->and($audit->subject_id)->toBe($schedule->id)
        ->and($audit->new_values)->toBe(['operational_schedule_id' => $schedule->id])
        ->and(Customer::query()->count())->toBe(1)
        ->and(FleetUnit::query()->count())->toBe(1)
        ->and(OperationalSchedule::query()->distinct('schedule_reference')->count('schedule_reference'))->toBe(1);
});

it('links a released Trucking Quotation manually without changing quotation data and allows multiple schedules', function () {
    $actor = operationalScheduleActor([
        'operational_schedules.create', 'fleet_units.view', 'operational_schedules.quotation_reference',
    ]);
    $salesCreator = operationalScheduleActor(['trucking_calculations.view', 'trucking_calculations.create'], 'SALES');
    $customer = operationalScheduleCustomer();
    $unit = operationalScheduleUnit($actor);
    $quotation = operationalScheduleTruckingQuotation($salesCreator, $customer);
    $before = $quotation->only(['status', 'currency', 'total_amount', 'customer_snapshot', 'source_snapshot', 'price_snapshot']);

    $this->actingAs($actor)->get(route('operational.schedules.create'))
        ->assertOk()->assertInertia(fn ($page) => $page->where('canReferenceQuotation', true)
        ->where('quotations.0.id', $quotation->id)
        ->missing('quotations.0.source_snapshot')
        ->missing('quotations.0.price_snapshot'));

    foreach ([1, 2] as $trip) {
        $this->actingAs($actor)->post(route('operational.schedules.store'), operationalSchedulePayload($customer, $unit, [
            'quotation_id' => $quotation->id,
            'driver_name' => 'Driver '.$trip,
            'scheduled_at' => $trip === 1 ? '2026-11-15T03:30:00.000Z' : '2026-11-15T04:30:00.000Z',
        ]))->assertRedirect();
    }

    $quotation->refresh();
    $schedules = OperationalSchedule::query()->where('quotation_id', $quotation->id)->get();
    expect($schedules)->toHaveCount(2)
        ->and($quotation->only(array_keys($before)))->toBe($before)
        ->and($quotation->operationalSchedules()->count())->toBe(2)
        ->and(DB::table('customer_purchase_orders')->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'operational_schedule.created')->whereJsonContains('new_values->quotation_id', $quotation->id)->count())->toBe(2);

    $viewer = operationalScheduleActor(['operational_schedules.view']);
    $this->actingAs($viewer)->get(route('operational.schedules.show', $schedules->first()))
        ->assertOk()->assertInertia(fn ($page) => $page->where('schedule.quotation.id', $quotation->id)
        ->where('schedule.quotation.quotation_uuid', $quotation->quotation_uuid));
});

it('rejects a second schedule for the same fleet unit at the same time', function (): void {
    $actor = operationalScheduleActor(operationalSchedulePermissions());
    $customer = operationalScheduleCustomer();
    $unit = operationalScheduleUnit($actor);
    $payload = operationalSchedulePayload($customer, $unit);

    $this->actingAs($actor)->post(route('operational.schedules.store'), $payload)->assertRedirect();
    $this->actingAs($actor)->post(route('operational.schedules.store'), $payload)
        ->assertSessionHasErrors('fleet_unit_id');

    expect(OperationalSchedule::query()->count())->toBe(1);
});

it('rejects draft, Trading, and mismatched-customer Quotation references', function () {
    $actor = operationalScheduleActor([
        'operational_schedules.create', 'fleet_units.view', 'operational_schedules.quotation_reference',
    ]);
    $customer = operationalScheduleCustomer();
    $otherCustomer = operationalScheduleCustomer('PT Other Schedule Customer');
    $unit = operationalScheduleUnit($actor);
    $draft = operationalScheduleTruckingQuotation($actor, $customer, 'draft');
    $trading = operationalScheduleTradingQuotation($actor, $customer);
    $otherCustomerQuotation = operationalScheduleTruckingQuotation($actor, $otherCustomer);

    foreach ([$draft, $trading, $otherCustomerQuotation] as $quotation) {
        $this->actingAs($actor)->post(route('operational.schedules.store'), operationalSchedulePayload($customer, $unit, [
            'quotation_id' => $quotation->id,
        ]))->assertSessionHasErrors('quotation_id');
    }
    $this->actingAs($actor)->post(route('operational.schedules.store'), operationalSchedulePayload($customer, $unit, [
        'quotation_id' => 999999,
    ]))->assertSessionHasErrors('quotation_id');

    expect(OperationalSchedule::query()->count())->toBe(0);
});

it('keeps Quotation selection permission and OPS scope separate from legacy schedule creation', function () {
    $creator = operationalScheduleActor(['operational_schedules.create', 'fleet_units.view']);
    $customer = operationalScheduleCustomer();
    $unit = operationalScheduleUnit($creator);
    $quotation = operationalScheduleTruckingQuotation($creator, $customer);

    $this->actingAs($creator)->get(route('operational.schedules.create'))
        ->assertOk()->assertInertia(fn ($page) => $page->where('canReferenceQuotation', false)->has('quotations', 0));
    $this->actingAs($creator)->post(route('operational.schedules.store'), operationalSchedulePayload($customer, $unit, [
        'quotation_id' => $quotation->id,
    ]))->assertSessionHasErrors('quotation_id');
    $this->actingAs($creator)->post(route('operational.schedules.store'), operationalSchedulePayload($customer, $unit))
        ->assertRedirect();

    $sales = operationalScheduleActor([
        'operational_schedules.create', 'fleet_units.view', 'operational_schedules.quotation_reference',
    ], 'SALES');
    $salesUnit = operationalScheduleUnit($sales, 'OPS-SCHED-UNIT-02');
    $this->actingAs($sales)->get(route('operational.schedules.create'))->assertForbidden();
    $this->actingAs($sales)->post(route('operational.schedules.store'), operationalSchedulePayload($customer, $salesUnit, [
        'quotation_id' => $quotation->id,
    ]))->assertForbidden();

    $superAdmin = operationalScheduleActor([
        'operational_schedules.create', 'fleet_units.view', 'operational_schedules.quotation_reference',
    ], 'OPS', true);
    $superAdminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();
    $superAdminRole->permissions()->detach(Permission::query()->where('slug', 'operational_schedules.quotation_reference')->pluck('id'));
    $this->actingAs($superAdmin)->get(route('operational.schedules.create'))
        ->assertOk()->assertInertia(fn ($page) => $page->where('canReferenceQuotation', false)->has('quotations', 0));
});

it('requires schedule permission, OPS scope, and Fleet Unit view permission', function () {
    $withoutPermission = operationalScheduleActor([], 'OPS');
    $this->actingAs($withoutPermission)->get(route('operational.schedules.index'))->assertForbidden();
    $this->actingAs($withoutPermission)->post(route('operational.schedules.store'), [])->assertForbidden();

    $sales = operationalScheduleActor(operationalSchedulePermissions(), 'SALES');
    $this->actingAs($sales)->get(route('operational.schedules.index'))->assertForbidden();

    $createOnly = operationalScheduleActor(['operational_schedules.create'], 'OPS');
    $this->actingAs($createOnly)->get(route('operational.schedules.create'))->assertForbidden();

    $admin = operationalScheduleActor(operationalSchedulePermissions(), 'OPS', true);
    $this->actingAs($admin)->get(route('operational.schedules.index'))->assertOk();

    $adminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();
    expect($adminRole->permissions()->whereIn('slug', [
        'operational_schedules.view', 'operational_schedules.create',
    ])->count())->toBe(2);
    $adminRole->permissions()->detach(Permission::query()->whereIn('slug', [
        'operational_schedules.view', 'operational_schedules.create', 'fleet_units.view',
    ])->pluck('id'));
    $this->actingAs($admin)->get(route('operational.schedules.index'))->assertForbidden();
    $this->actingAs($admin)->get(route('operational.schedules.create'))->assertForbidden();
});

it('exposes only minimal Customer and authorized Unit references without Customer Sales permission', function () {
    $actor = operationalScheduleActor(['operational_schedules.create', 'fleet_units.view']);
    $customer = operationalScheduleCustomer();
    $unit = operationalScheduleUnit($actor);

    $this->actingAs($actor)->get(route('operational.schedules.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('operational/schedules/create')
            ->where('customers.0.id', $customer->id)
            ->where('customers.0.customer_code', $customer->customer_code)
            ->where('customers.0.name', $customer->name)
            ->missing('customers.0.notes')
            ->missing('customers.0.responsible_user_id')
            ->where('units.0.id', $unit->id)
            ->where('timezone', config('app.timezone')));

    expect($actor->hasPermission('customers.view'))->toBeFalse();
});

it('validates Customer, Unit, required text, and timezone-qualified timestamp', function () {
    $actor = operationalScheduleActor(operationalSchedulePermissions());
    $customer = operationalScheduleCustomer();
    $unit = operationalScheduleUnit($actor);

    $this->actingAs($actor)->post(route('operational.schedules.store'), operationalSchedulePayload($customer, $unit, [
        'customer_id' => 999999,
        'fleet_unit_id' => 999999,
        'scheduled_at' => '2026-11-15T10:30',
        'driver_name' => '',
        'route_description' => '',
    ]))->assertSessionHasErrors(['customer_id', 'fleet_unit_id', 'scheduled_at', 'driver_name', 'route_description']);

    expect(OperationalSchedule::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'operational_schedule.created')->count())->toBe(0);
});

it('supports search, pagination and detail across shared OPS schedules', function () {
    $creator = operationalScheduleActor(['operational_schedules.create', 'fleet_units.view']);
    $viewer = operationalScheduleActor(['operational_schedules.view']);
    $customer = operationalScheduleCustomer('PT Searchable Schedule Customer');
    $unit = operationalScheduleUnit($creator);

    for ($index = 1; $index <= 12; $index++) {
        OperationalSchedule::query()->create([
            'schedule_reference' => 'SCH-'.strtoupper((string) Str::uuid()),
            'scheduled_at' => '2026-11-15 10:00:00+07:00',
            'customer_id' => $customer->id,
            'fleet_unit_id' => $unit->id,
            'driver_name' => $index === 1 ? 'Driver Search Target' : 'Driver '.$index,
            'route_description' => 'Rute '.$index,
            'status' => 'draft',
            'created_by' => $creator->id,
        ]);
    }
    expect(OperationalSchedule::query()->distinct('schedule_reference')->count('schedule_reference'))->toBe(12);

    $this->actingAs($viewer)->get(route('operational.schedules.index', ['search' => 'Search Target']))
        ->assertOk()->assertInertia(fn ($page) => $page->where('schedules.total', 1)
        ->where('schedules.data.0.driver_name', 'Driver Search Target'));
    $this->actingAs($viewer)->get(route('operational.schedules.index', ['page' => 2]))
        ->assertOk()->assertInertia(fn ($page) => $page->where('schedules.last_page', 2)
        ->where('schedules.current_page', 2)->has('schedules.data', 2));

    $schedule = OperationalSchedule::query()->firstOrFail();
    $this->actingAs($viewer)->get(route('operational.schedules.show', $schedule))
        ->assertOk()->assertInertia(fn ($page) => $page->component('operational/schedules/show')
        ->where('schedule.id', $schedule->id)->where('schedule.status', 'draft'));
});

it('rejects a non-draft status at the database boundary', function () {
    $actor = operationalScheduleActor(operationalSchedulePermissions());
    $customer = operationalScheduleCustomer();
    $unit = operationalScheduleUnit($actor);

    expect(fn () => OperationalSchedule::query()->create([
        'schedule_reference' => 'SCH-'.strtoupper((string) Str::uuid()),
        'scheduled_at' => '2026-11-15T03:30:00Z',
        'customer_id' => $customer->id,
        'fleet_unit_id' => $unit->id,
        'driver_name' => 'Budi Santoso',
        'route_description' => 'Route',
        'status' => 'dispatched',
        'created_by' => $actor->id,
    ]))->toThrow(QueryException::class);
});

it('shares the operational schedule menu flag according to the effective view permission', function () {
    $viewer = operationalScheduleActor(['operational_schedules.view']);
    $this->actingAs($viewer)->get(route('operational.schedules.index'))
        ->assertOk()->assertInertia(fn ($page) => $page->where('auth.canViewOperationalSchedules', true));

    $withoutPermission = operationalScheduleActor([], 'OPS');
    $this->actingAs($withoutPermission)->get(route('dashboard'))
        ->assertOk()->assertInertia(fn ($page) => $page->where('auth.canViewOperationalSchedules', false));
});
