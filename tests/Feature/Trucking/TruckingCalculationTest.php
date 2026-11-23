<?php

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Permission;
use App\Models\Position;
use App\Models\Role;
use App\Models\TruckingCalculation;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(RbacSeeder::class);
});

function truckingAdmin(): User
{
    $user = User::factory()->create(['is_active' => true]);
    $user->roles()->attach(Role::query()->where('slug', 'super_admin')->value('id'));

    return $user;
}

function truckingInput(array $overrides = []): array
{
    return array_replace_recursive([
        'vehicle_unit' => 'CDD 6 Roda',
        'pickup' => ['name' => 'Gudang Jakarta', 'address' => 'Jakarta'],
        'destinations' => [['name' => 'Toko Bandung', 'address' => 'Bandung', 'distance_km' => '150.5']],
        'toll_cost' => '25000.00',
        'operational_parameters' => ['fuel_efficiency_km_l' => '5.5'],
        'costs' => [
            ['code' => 'fuel', 'label' => 'BBM', 'amount' => '100000.00'],
            ['code' => 'driver', 'label' => 'Sopir', 'amount' => '50000.00'],
        ],
    ], $overrides);
}

it('stores exact cost, markup and selling price snapshots and audits creation', function () {
    $actor = truckingAdmin();

    $response = $this->actingAs($actor)->post(route('sales.trucking.store'), truckingInput());
    $calculation = TruckingCalculation::query()->firstOrFail();

    $response->assertRedirect(route('sales.trucking.show', $calculation));
    expect($calculation->total_capital)->toBe('175000.00')
        ->and($calculation->markup_percent)->toBe('50.0000')
        ->and($calculation->markup_amount)->toBe('87500.00')
        ->and($calculation->selling_price)->toBe('262500.00')
        ->and($calculation->cost_breakdown_snapshot['items'])->toHaveCount(3)
        ->and($calculation->input_snapshot['destinations'][0]['distance_km'])->toBe('150.5');

    expect(AuditLog::query()->where('action', 'trucking_calculation.created')->count())->toBe(1);
});

it('keeps the original snapshot when recalculating and links the new snapshot', function () {
    $actor = truckingAdmin();
    $this->actingAs($actor)->post(route('sales.trucking.store'), truckingInput());
    $original = TruckingCalculation::query()->firstOrFail();

    $input = truckingInput();
    $input['costs'] = [['code' => 'fuel', 'label' => 'BBM baru', 'amount' => '200000.00']];
    $input['toll_cost'] = '0.00';
    $this->post(route('sales.trucking.recalculate', $original), $input)->assertRedirect();

    $original->refresh();
    $recalculated = TruckingCalculation::query()->whereKeyNot($original->id)->firstOrFail();
    expect($original->selling_price)->toBe('262500.00')
        ->and($recalculated->selling_price)->toBe('300000.00')
        ->and($recalculated->recalculated_from_id)->toBe($original->id)
        ->and(AuditLog::query()->where('action', 'trucking_calculation.recalculated')->count())->toBe(1);
});

it('scopes sales history to its creator and denies access to another sales user snapshot', function () {
    $department = Department::query()->create(['name' => 'Sales & Marketing', 'code' => 'SALES', 'is_active' => true]);
    $position = Position::query()->create(['name' => 'Sales Staff', 'code' => 'SALES-STAFF', 'department_id' => $department->id, 'is_active' => true]);
    $role = Role::query()->create(['name' => 'Sales Calculator', 'slug' => 'sales_calculator']);
    $role->permissions()->sync([
        Permission::query()->where('slug', 'trucking_calculations.view')->value('id'),
        Permission::query()->where('slug', 'trucking_calculations.create')->value('id'),
    ]);
    $first = User::factory()->create(['is_active' => true, 'position_id' => $position->id]);
    $second = User::factory()->create(['is_active' => true, 'position_id' => $position->id]);
    $first->roles()->attach($role->id);
    $second->roles()->attach($role->id);

    $this->actingAs($first)->post(route('sales.trucking.store'), truckingInput());
    $calculation = TruckingCalculation::query()->firstOrFail();
    $this->actingAs($second)->get(route('sales.trucking.index'))->assertOk()->assertInertia(fn ($page) => $page->has('calculations.data', 0));
    $this->actingAs($second)->get(route('sales.trucking.show', $calculation))->assertForbidden();
});

it('rejects malformed money values', function () {
    $this->actingAs(truckingAdmin())->from('/sales/trucking')->post(route('sales.trucking.store'), truckingInput([
        'costs' => [['code' => 'fuel', 'label' => 'BBM', 'amount' => '1e6']],
    ]))->assertSessionHasErrors('costs.0.amount');
});

it('rejects monetary overflow with field validation instead of corrupting integer arithmetic', function () {
    $actor = truckingAdmin();

    $this->actingAs($actor)->from('/sales/trucking')->post(route('sales.trucking.store'), truckingInput([
        'toll_cost' => '999999999999999999.99',
    ]))->assertSessionHasErrors('toll_cost');

    $this->actingAs($actor)->from('/sales/trucking')->post(route('sales.trucking.store'), truckingInput([
        'toll_cost' => '0.00',
        'costs' => [['code' => 'fuel', 'label' => 'BBM', 'amount' => '99999999999999.99', 'quantity' => '100000000']],
    ]))->assertSessionHasErrors('costs.0.quantity');

    expect(TruckingCalculation::query()->count())->toBe(0);
});

it('handles zero and half-cent rounding exactly and rejects negative cost input', function () {
    $actor = truckingAdmin();
    $payload = truckingInput();
    $payload['toll_cost'] = '0.00';
    $payload['costs'] = [['code' => 'fuel', 'label' => 'BBM', 'amount' => '0.01', 'quantity' => '0.5']];

    $this->actingAs($actor)->post(route('sales.trucking.store'), $payload)->assertRedirect();
    $rounded = TruckingCalculation::query()->firstOrFail();
    expect($rounded->total_capital)->toBe('0.01')
        ->and($rounded->markup_amount)->toBe('0.01')
        ->and($rounded->selling_price)->toBe('0.02');

    $zeroPayload = truckingInput();
    $zeroPayload['toll_cost'] = '0.00';
    $zeroPayload['costs'] = [['code' => 'fuel', 'label' => 'BBM', 'amount' => '0.00']];
    $this->actingAs($actor)->post(route('sales.trucking.store'), $zeroPayload)->assertRedirect();
    expect(TruckingCalculation::query()->count())->toBe(2)
        ->and(TruckingCalculation::query()->latest('id')->firstOrFail()->selling_price)->toBe('0.00');

    $negativePayload = truckingInput();
    $negativePayload['costs'] = [['code' => 'fuel', 'label' => 'BBM', 'amount' => '-0.01']];
    $this->actingAs($actor)->from('/sales/trucking')->post(route('sales.trucking.store'), $negativePayload)
        ->assertSessionHasErrors('costs.0.amount');
});

it('rejects JSON numeric cost quantities so money calculations receive decimal strings only', function () {
    $payload = truckingInput();
    $payload['costs'] = [['code' => 'fuel', 'label' => 'BBM', 'amount' => '100.00', 'quantity' => 1.25]];

    $this->actingAs(truckingAdmin())->postJson(route('sales.trucking.store'), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('costs.0.quantity');

    expect(TruckingCalculation::query()->count())->toBe(0);
});

it('reapplies the snapshot trigger idempotently and keeps rollback safe', function () {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Requires PostgreSQL.');
    }

    $this->actingAs(truckingAdmin())->post(route('sales.trucking.store'), truckingInput())->assertRedirect();
    $calculation = TruckingCalculation::query()->firstOrFail();
    $migration = require database_path('migrations/2026_11_09_000002_protect_trucking_calculation_snapshots.php');

    $migration->down();
    $migration->down();
    $migration->up();
    $migration->up();

    expect(DB::table('pg_trigger')
        ->where('tgname', 'trucking_calculations_immutable')
        ->whereRaw("tgrelid = 'trucking_calculations'::regclass")
        ->where('tgisinternal', false)
        ->count())->toBe(1);

    expect(fn () => DB::transaction(fn () => DB::table('trucking_calculations')
        ->where('id', $calculation->id)
        ->update(['selling_price' => '1.00'])))
        ->toThrow(QueryException::class);
});
