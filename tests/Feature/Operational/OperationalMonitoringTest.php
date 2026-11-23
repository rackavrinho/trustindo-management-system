<?php

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Department;
use App\Models\FleetUnit;
use App\Models\OperationalSchedule;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RbacSeeder::class);
});

function monitoringActor(array $permissions, string $department = 'OPS', bool $superAdmin = false): User
{
    $dept = Department::query()->firstOrCreate(['code' => $department], ['name' => $department, 'is_active' => true]);
    $position = $dept->positions()->create(['name' => 'Monitoring test user', 'code' => 'MON-'.Str::random(8), 'is_active' => true]);
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'position_id' => $position->id]);
    $role = $superAdmin
        ? Role::query()->where('slug', 'super_admin')->firstOrFail()
        : Role::query()->create(['name' => 'Monitoring role '.Str::random(5), 'slug' => 'monitor_'.Str::lower(Str::random(12))]);
    $role->permissions()->syncWithoutDetaching(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
    $user->roles()->attach($role->id);

    return $user;
}

function monitoringCustomer(string $name = 'PT Monitoring Customer'): Customer
{
    $id = DB::table('customers')->insertGetId([
        'customer_code' => 'CUS-'.Str::upper(Str::random(8)),
        'name' => $name,
        'notes' => 'Sensitive Customer note',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return Customer::query()->findOrFail($id);
}

function monitoringUnit(User $actor, string $unitCode = 'MON-UNIT-01'): FleetUnit
{
    return FleetUnit::query()->create([
        'unit_code' => $unitCode,
        'license_plate' => 'B '.random_int(1000, 9999).' MNO',
        'unit_name' => 'Monitoring Unit',
        'created_by' => $actor->id,
    ]);
}

function monitoringSchedule(User $actor, Customer $customer, FleetUnit $unit, int $index = 1): OperationalSchedule
{
    return OperationalSchedule::query()->create([
        'schedule_reference' => 'SCH-'.strtoupper((string) Str::uuid()),
        'scheduled_at' => '2026-11-15 10:00:00+07:00',
        'customer_id' => $customer->id,
        'fleet_unit_id' => $unit->id,
        'driver_name' => $index === 1 ? 'Driver Search Key' : 'Driver '.$index,
        'route_description' => 'Gudang → Customer '.$index,
        'status' => 'draft',
        'created_by' => $actor->id,
    ]);
}

it('shows real Unit count and draft schedules without fabricating telematics or milestones', function () {
    $actor = monitoringActor(['operational_monitoring.view']);
    $customer = monitoringCustomer();
    $unit = monitoringUnit($actor);
    $schedule = monitoringSchedule($actor, $customer, $unit);
    $auditCount = AuditLog::query()->count();

    $this->actingAs($actor)->get(route('operational.monitoring.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('operational/monitoring/index')
            ->where('auth.canViewOperationalMonitoring', true)
            ->where('metrics.total_units', 1)
            ->where('metrics.moving', null)
            ->where('metrics.stopped', null)
            ->where('metrics.completed_jobs', null)
            ->where('schedules.data.0.id', $schedule->id)
            ->where('schedules.data.0.status', 'draft')
            ->where('schedules.data.0.attended_at', null)
            ->where('schedules.data.0.departed_at', null)
            ->where('schedules.data.0.arrived_at', null)
            ->where('schedules.data.0.completed_at', null)
            ->where('cartrack.connected', false)
            ->where('cartrack.message', 'Integrasi Cartrack belum terhubung.')
            ->missing('schedules.data.0.customer_notes')
            ->missing('purchase_orders')
            ->missing('delivery_notes'));

    expect($actor->hasPermission('operational_schedules.view'))->toBeFalse()
        ->and($actor->hasPermission('fleet_units.view'))->toBeFalse()
        ->and(AuditLog::query()->count())->toBe($auditCount)
        ->and($schedule->refresh()->status)->toBe('draft');
});

it('requires explicit permission, active OPS scope, and explicit Super Admin grant', function () {
    $withoutPermission = monitoringActor([]);
    $this->actingAs($withoutPermission)->get(route('operational.monitoring.index'))->assertForbidden();

    $nonOps = monitoringActor(['operational_monitoring.view'], 'SALES');
    $this->actingAs($nonOps)->get(route('operational.monitoring.index'))->assertForbidden();

    $inactiveUser = monitoringActor(['operational_monitoring.view']);
    $inactiveUser->forceFill(['is_active' => false])->save();
    $this->actingAs($inactiveUser)->get(route('operational.monitoring.index'))->assertRedirect(route('login'));

    $inactivePosition = monitoringActor(['operational_monitoring.view']);
    $inactivePosition->position()->update(['is_active' => false]);
    $this->actingAs($inactivePosition)->get(route('operational.monitoring.index'))->assertForbidden();

    $adminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();
    expect($adminRole->permissions()->where('slug', 'operational_monitoring.view')->count())->toBe(1);
    $admin = monitoringActor([], 'OPS', true);
    $this->actingAs($admin)->get(route('operational.monitoring.index'))->assertOk();
    $adminRole->permissions()->detach(Permission::query()->where('slug', 'operational_monitoring.view')->firstOrFail()->id);
    $this->actingAs($admin)->get(route('operational.monitoring.index'))->assertForbidden();
});

it('does not grant Customer, PO or Schedule module access to monitoring-only users', function () {
    $actor = monitoringActor(['operational_monitoring.view']);
    $customer = monitoringCustomer();
    $unit = monitoringUnit($actor);
    monitoringSchedule($actor, $customer, $unit);

    $this->actingAs($actor)->get(route('sales.customers.index'))->assertForbidden();
    $this->actingAs($actor)->get(route('sales.customer-pos.index'))->assertForbidden();
    $this->actingAs($actor)->get(route('operational.schedules.index'))->assertForbidden();

    $this->actingAs($actor)->get(route('operational.monitoring.index'))
        ->assertOk()->assertInertia(fn ($page) => $page
        ->where('schedules.data.0.customer_name', $customer->name)
        ->missing('customer.notes')
        ->missing('customers'));
});

it('filters monitoring rows by Unit and search term and paginates results', function () {
    $actor = monitoringActor(['operational_monitoring.view']);
    $customer = monitoringCustomer('Search Customer');
    $unitOne = monitoringUnit($actor, 'MON-UNIT-01');
    $unitTwo = monitoringUnit($actor, 'MON-UNIT-02');
    for ($index = 1; $index <= 12; $index++) {
        monitoringSchedule($actor, $customer, $index % 2 === 0 ? $unitTwo : $unitOne, $index);
    }

    $this->actingAs($actor)->get(route('operational.monitoring.index', ['search' => 'Search Key', 'unit_id' => $unitOne->id]))
        ->assertOk()->assertInertia(fn ($page) => $page->where('schedules.total', 1)
        ->where('schedules.data.0.unit_code', $unitOne->unit_code));
    $this->actingAs($actor)->get(route('operational.monitoring.index', ['page' => 2]))
        ->assertOk()->assertInertia(fn ($page) => $page->where('schedules.last_page', 2)
        ->where('schedules.current_page', 2)->has('schedules.data', 2));
});

it('shows honest empty metrics when there are no units or draft schedules', function () {
    $actor = monitoringActor(['operational_monitoring.view']);

    $this->actingAs($actor)->get(route('operational.monitoring.index'))
        ->assertOk()->assertInertia(fn ($page) => $page->where('metrics.total_units', 0)
        ->where('metrics.moving', null)->where('metrics.stopped', null)
        ->where('metrics.completed_jobs', null)->has('schedules.data', 0));
});
