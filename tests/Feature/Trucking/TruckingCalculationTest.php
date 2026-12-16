<?php

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Department;
use App\Models\Permission;
use App\Models\Position;
use App\Models\Role;
use App\Models\TruckingCalculation;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RbacSeeder::class);
});

function truckingAdmin(): User
{
    $user = User::factory()->create(['is_active' => true]);
    $user->roles()->attach(Role::query()->where('slug', 'super_admin')->value('id'));

    return $user;
}

function truckingInput(array $overrides = [], ?User $actor = null): array
{
    $input = [
        'vehicle_unit' => 'CDD 6 Roda',
        'pickup' => ['name' => 'Gudang Jakarta', 'address' => 'Jakarta'],
        'destinations' => [['name' => 'Toko Bandung', 'address' => 'Bandung', 'distance_km' => '150.5']],
        'toll_cost' => '25000.00',
        'operational_parameters' => ['fuel_efficiency_km_per_liter' => '5.5'],
        'costs' => [
            ['code' => 'fuel', 'label' => 'BBM', 'amount' => '100000.00'],
            ['code' => 'driver', 'label' => 'Sopir', 'amount' => '50000.00'],
        ],
    ];
    $actor ??= auth()->user();
    if (config('business_data_lifecycle.quotation_department_ownership_enabled')
        && ($actor?->hasRole('admin') || $actor?->hasRole('super_admin'))) {
        $input['department_id'] = Department::query()->firstOrCreate(
            ['code' => 'SALES'],
            ['name' => 'Sales & Marketing', 'is_active' => true],
        )->id;
    }

    return array_replace_recursive($input, $overrides);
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

it('stores explicit Sales Department ownership for new calculations and keeps it when the creator changes Department', function () {
    config(['business_data_lifecycle.quotation_department_ownership_enabled' => true]);
    $sales = Department::query()->create(['name' => 'Sales & Marketing', 'code' => 'SALES', 'is_active' => true]);
    $ops = Department::query()->create(['name' => 'Operations', 'code' => 'OPS', 'is_active' => true]);
    $position = Position::query()->create(['name' => 'Sales Staff', 'code' => 'SALES-'.uniqid(), 'department_id' => $sales->id, 'is_active' => true]);
    $role = Role::query()->where('slug', 'user')->firstOrFail();
    $role->permissions()->sync(Permission::query()->whereIn('slug', ['trucking_calculations.view', 'trucking_calculations.create'])->pluck('id'));
    $actor = User::factory()->create(['is_active' => true, 'position_id' => $position->id]);
    $actor->roles()->attach($role->id);
    $actor->configureModuleAccess(['sales']);

    $this->actingAs($actor)->post(route('sales.trucking.store'), truckingInput())->assertRedirect();
    $calculation = TruckingCalculation::query()->firstOrFail();
    expect((int) $calculation->department_id)->toBe((int) $sales->id)
        ->and((int) $calculation->created_by)->toBe((int) $actor->id);

    $this->actingAs($actor)->post(route('sales.trucking.recalculate', $calculation), truckingInput())->assertRedirect();
    $recalculation = TruckingCalculation::query()->where('recalculated_from_id', $calculation->id)->firstOrFail();
    expect((int) $recalculation->department_id)->toBe((int) $sales->id);
    $this->actingAs($actor)->from('/sales/trucking')->post(route('sales.trucking.store'), truckingInput(['department_id' => $ops->id]))
        ->assertSessionHasErrors('department_id');
    expect(TruckingCalculation::query()->count())->toBe(2);

    $newPosition = Position::query()->create(['name' => 'Operations Staff', 'code' => 'OPS-'.uniqid(), 'department_id' => $ops->id, 'is_active' => true]);
    $actor->forceFill(['position_id' => $newPosition->id])->save();
    expect((int) $calculation->fresh()->department_id)->toBe((int) $sales->id);
});

it('rejects an Admin or Super Admin calculation with an invalid or out-of-scope Department', function () {
    config(['business_data_lifecycle.quotation_department_ownership_enabled' => true]);
    $actor = truckingAdmin();
    $this->actingAs($actor)->from('/sales/trucking')->post(route('sales.trucking.store'), truckingInput(['department_id' => 999999]))
        ->assertSessionHasErrors('department_id');
    expect(TruckingCalculation::query()->count())->toBe(0);
});

it('allows an Admin to select an explicit Department only inside its effective scope', function () {
    config(['business_data_lifecycle.quotation_department_ownership_enabled' => true]);
    $sales = Department::query()->create(['name' => 'Sales & Marketing', 'code' => 'SALES', 'is_active' => true]);
    $ops = Department::query()->create(['name' => 'Operations', 'code' => 'OPS', 'is_active' => true]);
    $role = Role::query()->where('slug', 'admin')->firstOrFail();
    $role->permissions()->syncWithoutDetaching(Permission::query()->whereIn('slug', ['trucking_calculations.view', 'trucking_calculations.create'])->pluck('id'));
    $actor = User::factory()->create(['is_active' => true]);
    $actor->roles()->attach($role->id);
    $actor->configureModuleAccess(['sales']);
    $actor->departmentAccessScopes()->sync([$sales->id]);

    $this->actingAs($actor)->post(route('sales.trucking.store'), truckingInput(['department_id' => $sales->id]))->assertRedirect();
    $this->actingAs($actor)->from('/sales/trucking')->post(route('sales.trucking.store'), truckingInput(['department_id' => $ops->id]))
        ->assertSessionHasErrors('department_id');
    expect(TruckingCalculation::query()->count())->toBe(1)
        ->and((int) TruckingCalculation::query()->firstOrFail()->department_id)->toBe((int) $sales->id);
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

it('preserves positive decimal rounding, allows zero optional costs, and rejects zero or negative results', function () {
    $actor = truckingAdmin();
    $payload = truckingInput([], $actor);
    $payload['toll_cost'] = '0.00';
    $payload['costs'] = [['code' => 'fuel', 'label' => 'BBM', 'amount' => '0.01', 'quantity' => '0.5']];

    $this->actingAs($actor)->post(route('sales.trucking.store'), $payload)->assertRedirect();
    $rounded = TruckingCalculation::query()->firstOrFail();
    expect($rounded->total_capital)->toBe('0.01')
        ->and($rounded->markup_amount)->toBe('0.01')
        ->and($rounded->selling_price)->toBe('0.02');

    $zeroPayload = truckingInput([], $actor);
    $zeroPayload['toll_cost'] = '0.00';
    $zeroPayload['costs'] = [['code' => 'fuel', 'label' => 'BBM', 'amount' => '0.00']];
    $this->actingAs($actor)->from('/sales/trucking')->post(route('sales.trucking.store'), $zeroPayload)
        ->assertSessionHasErrors('costs');
    expect(TruckingCalculation::query()->count())->toBe(1);

    $smallRoundedToZero = truckingInput([], $actor);
    $smallRoundedToZero['toll_cost'] = '0.00';
    $smallRoundedToZero['costs'] = [['code' => 'fuel', 'label' => 'BBM', 'amount' => '0.01', 'quantity' => '0.01']];
    $this->actingAs($actor)->from('/sales/trucking')->post(route('sales.trucking.store'), $smallRoundedToZero)
        ->assertSessionHasErrors('costs');

    $optionalZeroCost = truckingInput([], $actor);
    $optionalZeroCost['toll_cost'] = '0.00';
    $optionalZeroCost['costs'][] = ['code' => 'other', 'label' => 'Biaya opsional', 'amount' => '0.00', 'quantity' => '1'];
    $this->actingAs($actor)->post(route('sales.trucking.store'), $optionalZeroCost)->assertRedirect();
    expect(TruckingCalculation::query()->count())->toBe(2)
        ->and(TruckingCalculation::query()->latest('id')->firstOrFail()->total_capital)->toBe('150000.00');

    $negativePayload = truckingInput([], $actor);
    $negativePayload['costs'] = [['code' => 'fuel', 'label' => 'BBM', 'amount' => '-0.01']];
    $this->actingAs($actor)->from('/sales/trucking')->post(route('sales.trucking.store'), $negativePayload)
        ->assertSessionHasErrors('costs.0.amount');
});

it('rejects zero required values while accepting valid positive decimal distances and quantities', function () {
    $actor = truckingAdmin();
    $allZero = truckingInput([], $actor);
    $allZero['destinations'][0]['distance_km'] = '0';
    $allZero['distance_km'] = '0';
    $allZero['toll_cost'] = '0.00';
    $allZero['operational_parameters'] = [
        'fuel_price_per_liter' => '0',
        'fuel_efficiency_km_per_liter' => '0',
        'working_hours' => '0',
    ];
    $allZero['costs'] = [['code' => 'fuel', 'label' => 'BBM', 'amount' => '0.00', 'quantity' => '0']];
    $this->actingAs($actor)->from('/sales/trucking')->post(route('sales.trucking.store'), $allZero)
        ->assertSessionHasErrors([
            'destinations.0.distance_km', 'distance_km', 'operational_parameters.fuel_price_per_liter',
            'operational_parameters.fuel_efficiency_km_per_liter', 'operational_parameters.working_hours', 'costs.0.quantity',
        ]);

    $zeroQuantity = truckingInput([], $actor);
    $zeroQuantity['costs'][0]['quantity'] = '0';
    $this->actingAs($actor)->from('/sales/trucking')->post(route('sales.trucking.store'), $zeroQuantity)
        ->assertSessionHasErrors('costs.0.quantity');

    $smallPositive = truckingInput([], $actor);
    $smallPositive['destinations'][0]['distance_km'] = '0.001';
    $smallPositive['toll_cost'] = '0.00';
    $smallPositive['costs'] = [['code' => 'fuel', 'label' => 'BBM', 'amount' => '0.01', 'quantity' => '0.5']];
    $this->actingAs($actor)->post(route('sales.trucking.store'), $smallPositive)->assertRedirect();
    expect(TruckingCalculation::query()->count())->toBe(1)
        ->and(TruckingCalculation::query()->firstOrFail()->total_capital)->toBe('0.01');
});

it('keeps zero markup valid when modal and rounded selling price remain positive', function () {
    config(['trucking.markup_percent' => '0.0000']);
    $actor = truckingAdmin();
    $payload = truckingInput(['toll_cost' => '0.00'], $actor);
    $payload['costs'] = [['code' => 'fuel', 'label' => 'BBM', 'amount' => '10.00', 'quantity' => '1']];
    $this->actingAs($actor)->post(route('sales.trucking.store'), $payload)->assertRedirect();

    $calculation = TruckingCalculation::query()->firstOrFail();
    expect($calculation->total_capital)->toBe('10.00')
        ->and($calculation->markup_percent)->toBe('0.0000')
        ->and($calculation->selling_price)->toBe('10.00');
});

it('hides Draft Quotation action on a historical Trucking calculation with zero calculated values', function () {
    $actor = truckingAdmin();
    $customer = Customer::query()->create(['name' => 'Historical Zero Trucking Customer']);
    $calculation = TruckingCalculation::query()->create([
        'calculation_uuid' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'created_by' => $actor->id,
        'status' => 'calculated',
        'currency' => 'IDR',
        'vehicle_unit' => 'CDD',
        'input_snapshot' => [],
        'cost_breakdown_snapshot' => ['items' => []],
        'result_snapshot' => ['total_capital' => '0.00', 'selling_price' => '0.00'],
        'total_capital' => '0.00',
        'markup_percent' => '50.0000',
        'markup_amount' => '0.00',
        'selling_price' => '0.00',
    ]);

    $this->actingAs($actor)->get(route('sales.trucking.show', $calculation))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('canCreateQuotation', false));
});

it('rejects JSON numeric cost quantities so money calculations receive decimal strings only', function () {
    $actor = truckingAdmin();
    $payload = truckingInput([], $actor);
    $payload['costs'] = [['code' => 'fuel', 'label' => 'BBM', 'amount' => '100.00', 'quantity' => 1.25]];

    $this->actingAs($actor)->postJson(route('sales.trucking.store'), $payload)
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
