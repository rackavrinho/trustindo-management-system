<?php

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\FleetUnit;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RbacSeeder::class);
});

function fleetUnitActor(array $permissions, string $department = 'OPS', bool $active = true): User
{
    $dept = Department::query()->firstOrCreate(['code' => $department], ['name' => $department, 'is_active' => true]);
    $position = $dept->positions()->create(['name' => 'Operations user', 'code' => 'OPS-'.Str::random(8), 'is_active' => true]);
    $user = User::factory()->create(['is_active' => $active, 'email_verified_at' => now(), 'position_id' => $position->id]);
    $role = Role::query()->create(['name' => 'Fleet unit role '.Str::random(5), 'slug' => 'fleet_'.Str::lower(Str::random(12))]);
    $role->permissions()->sync(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
    $user->roles()->attach($role->id);

    return $user;
}

function fleetUnitPayload(array $overrides = []): array
{
    return array_replace([
        'unit_code' => 'OPS-UNIT-001',
        'license_plate' => 'B 1234 XYZ',
        'unit_name' => 'Truk Box',
    ], $overrides);
}

function fleetUnitPermissions(): array
{
    return ['fleet_units.view', 'fleet_units.create'];
}

it('allows an authorized active OPS user to list and create a fleet unit and records minimal audit', function () {
    $actor = fleetUnitActor(fleetUnitPermissions());

    $this->actingAs($actor)->get(route('operational.fleet-units.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('operational/fleet-units/index')
            ->where('auth.canViewFleetUnits', true)
            ->where('canCreate', true));

    $this->actingAs($actor)->post(route('operational.fleet-units.store'), fleetUnitPayload())
        ->assertRedirect();

    $unit = FleetUnit::query()->firstOrFail();
    $audit = AuditLog::query()->where('action', 'fleet_unit.created')->firstOrFail();
    expect($unit->unit_code)->toBe('OPS-UNIT-001')
        ->and($unit->license_plate)->toBe('B 1234 XYZ')
        ->and($unit->created_by)->toBe($actor->id)
        ->and($audit->actor_id)->toBe($actor->id)
        ->and($audit->subject_id)->toBe($unit->id)
        ->and($audit->new_values)->toBe(['fleet_unit_id' => $unit->id]);
});

it('normalizes values consistently and rejects duplicate unit codes and license plates', function () {
    $actor = fleetUnitActor(fleetUnitPermissions());
    $this->actingAs($actor)->post(route('operational.fleet-units.store'), fleetUnitPayload())->assertRedirect();

    $this->actingAs($actor)->post(route('operational.fleet-units.store'), fleetUnitPayload([
        'unit_code' => '  ops-unit-001 ',
        'license_plate' => 'C 9988 QWE',
    ]))->assertSessionHasErrors('unit_code');

    $this->actingAs($actor)->post(route('operational.fleet-units.store'), fleetUnitPayload([
        'unit_code' => 'OPS-UNIT-002',
        'license_plate' => 'b    1234 xyz',
    ]))->assertSessionHasErrors('license_plate');

    expect(FleetUnit::query()->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'fleet_unit.created')->count())->toBe(1);
});

it('rejects invalid fields and enforces database canonical form', function () {
    $actor = fleetUnitActor(fleetUnitPermissions());
    $this->actingAs($actor)->post(route('operational.fleet-units.store'), fleetUnitPayload([
        'unit_code' => 'invalid code',
        'license_plate' => 'B@1234',
        'unit_name' => str_repeat('x', 121),
    ]))->assertSessionHasErrors(['unit_code', 'license_plate', 'unit_name']);

    expect(FleetUnit::query()->count())->toBe(0);

    expect(fn () => FleetUnit::query()->create([
        'unit_code' => 'lowercase',
        'license_plate' => 'B 1234 XYZ',
        'created_by' => $actor->id,
    ]))->toThrow(QueryException::class);
});

it('requires explicit permission and active OPS scope except explicit Super Admin grants', function () {
    $withoutPermission = fleetUnitActor([], 'OPS');
    $this->actingAs($withoutPermission)->get(route('operational.fleet-units.index'))->assertForbidden();
    $this->actingAs($withoutPermission)->post(route('operational.fleet-units.store'), fleetUnitPayload())->assertForbidden();

    $sales = fleetUnitActor(fleetUnitPermissions(), 'SALES');
    $this->actingAs($sales)->get(route('operational.fleet-units.index'))->assertForbidden();

    $adminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();
    expect($adminRole->permissions()->whereIn('slug', ['fleet_units.view', 'fleet_units.create'])->count())->toBe(2);
    $admin = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $admin->roles()->attach($adminRole->id);
    $this->actingAs($admin)->get(route('operational.fleet-units.index'))->assertOk();
    $adminRole->permissions()->detach(Permission::query()->whereIn('slug', ['fleet_units.view', 'fleet_units.create'])->pluck('id'));
    $this->actingAs($admin)->get(route('operational.fleet-units.index'))->assertForbidden();
    $this->actingAs($admin)->post(route('operational.fleet-units.store'), fleetUnitPayload())->assertForbidden();
});

it('shares the authorized menu flag only with authorized users and keeps Unit permissions out of other roles', function () {
    $ops = fleetUnitActor(['fleet_units.view'], 'OPS');
    $this->actingAs($ops)->get(route('operational.fleet-units.index'))
        ->assertOk()->assertInertia(fn ($page) => $page->where('auth.canViewFleetUnits', true));

    $sales = fleetUnitActor([], 'SALES');
    $this->actingAs($sales)->get(route('dashboard'))
        ->assertOk()->assertInertia(fn ($page) => $page->where('auth.canViewFleetUnits', false));

    expect(Role::query()->where('slug', 'super_admin')->firstOrFail()->permissions()->whereIn('slug', ['fleet_units.view', 'fleet_units.create'])->count())->toBe(2)
        ->and(Permission::query()->whereIn('slug', ['fleet_units.view', 'fleet_units.create'])->count())->toBe(2);
});

it('supports shared Unit visibility, search, pagination and detail within authorized OPS scope', function () {
    $creator = fleetUnitActor(['fleet_units.create'], 'OPS');
    $viewer = fleetUnitActor(['fleet_units.view'], 'OPS');
    for ($index = 1; $index <= 12; $index++) {
        FleetUnit::query()->create([
            'unit_code' => sprintf('UNIT-%03d', $index),
            'license_plate' => sprintf('B %04d QWE', $index),
            'unit_name' => $index === 1 ? 'Long Haul Truck' : 'Truck '.$index,
            'created_by' => $creator->id,
        ]);
    }

    $this->actingAs($viewer)->get(route('operational.fleet-units.index', ['search' => 'Long Haul']))
        ->assertOk()->assertInertia(fn ($page) => $page->where('units.total', 1)->where('units.data.0.unit_code', 'UNIT-001'));
    $this->actingAs($viewer)->get(route('operational.fleet-units.index', ['page' => 2]))
        ->assertOk()->assertInertia(fn ($page) => $page->where('units.last_page', 2)->where('units.current_page', 2)->has('units.data', 2));
    $unit = FleetUnit::query()->firstOrFail();
    $this->actingAs($viewer)->get(route('operational.fleet-units.show', $unit))
        ->assertOk()->assertInertia(fn ($page) => $page->component('operational/fleet-units/show')->where('unit.id', $unit->id));
});

it('does not grant new operational access to Sales, Purchasing or Accounting users', function () {
    $ops = fleetUnitActor(fleetUnitPermissions(), 'OPS');
    $this->actingAs($ops)->post(route('operational.fleet-units.store'), fleetUnitPayload())->assertRedirect();
    $unit = FleetUnit::query()->firstOrFail();

    foreach (['SALES', 'PURCHASING', 'ACC'] as $department) {
        $actor = fleetUnitActor(fleetUnitPermissions(), $department);
        $this->actingAs($actor)->get(route('operational.fleet-units.index'))->assertForbidden();
        $this->actingAs($actor)->get(route('operational.fleet-units.show', $unit))->assertForbidden();
    }
});

it('requires an active user and active OPS department and position', function () {
    $inactiveUser = fleetUnitActor(fleetUnitPermissions(), 'OPS', false);
    $this->actingAs($inactiveUser)->get(route('operational.fleet-units.index'))->assertRedirect(route('login'));

    $inactivePosition = fleetUnitActor(fleetUnitPermissions(), 'OPS');
    $inactivePosition->position()->update(['is_active' => false]);
    $this->actingAs($inactivePosition)->get(route('operational.fleet-units.index'))->assertForbidden();

    $inactiveDepartment = fleetUnitActor(fleetUnitPermissions(), 'OPS');
    $inactiveDepartment->position()->firstOrFail()->department()->update(['is_active' => false]);
    $this->actingAs($inactiveDepartment)->get(route('operational.fleet-units.index'))->assertForbidden();
});
