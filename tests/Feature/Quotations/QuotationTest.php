<?php

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Department;
use App\Models\Permission;
use App\Models\Quotation;
use App\Models\Role;
use App\Models\TradingCalculation;
use App\Models\TruckingCalculation;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RbacSeeder::class);
});

function quotationCustomer(string $name = 'Customer Quotation'): Customer
{
    return Customer::query()->create(['name' => $name]);
}

function quotationUser(array $permissions, ?string $departmentCode = null): User
{
    $user = User::factory()->create(['is_active' => true]);
    $role = Role::query()->create(['name' => 'Quotation Test Role', 'slug' => 'quotation_test_'.uniqid()]);
    $role->permissions()->sync(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
    if ($departmentCode !== null) {
        $department = Department::query()->firstOrCreate(
            ['code' => $departmentCode],
            ['name' => 'Sales & Marketing', 'is_active' => true]
        );
        $position = $department->positions()->create([
            'name' => 'Sales Quotation',
            'code' => 'SALES-'.uniqid(),
            'is_active' => true,
        ]);
        $user->position_id = $position->id;
        $user->save();
    }
    $user->roles()->attach($role->id);

    return $user;
}

function quotationTradingSource(Customer $customer, User $creator): TradingCalculation
{
    return TradingCalculation::query()->create([
        'calculation_uuid' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'created_by' => $creator->id,
        'transaction_name' => 'Pengadaan barang',
        'status' => 'draft',
        'currency' => 'IDR',
        'input_snapshot' => ['transaction_name' => 'Pengadaan barang'],
        'items_snapshot' => ['items' => [['name' => 'Barang A', 'quantity' => '2.0000', 'unit' => 'pcs', 'capital_price' => '100000.00', 'line_total' => '200000.00']]],
        'costs_snapshot' => ['additional_costs' => []],
        'result_snapshot' => ['selling_price' => '250000.00'],
        'total_capital' => '200000.00',
        'markup_percent' => '25.0000',
        'markup_amount' => '50000.00',
        'selling_price' => '250000.00',
    ]);
}

function quotationTruckingSource(Customer $customer, User $creator): TruckingCalculation
{
    return TruckingCalculation::query()->create([
        'calculation_uuid' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'created_by' => $creator->id,
        'status' => 'calculated',
        'currency' => 'IDR',
        'vehicle_unit' => 'CDD 6 Roda',
        'input_snapshot' => ['vehicle_unit' => 'CDD 6 Roda'],
        'cost_breakdown_snapshot' => ['items' => [['code' => 'fuel', 'line_total' => '100000.00']]],
        'result_snapshot' => ['selling_price' => '150000.00'],
        'total_capital' => '100000.00',
        'markup_percent' => '50.0000',
        'markup_amount' => '50000.00',
        'selling_price' => '150000.00',
    ]);
}

function quotationPermissions(): array
{
    return ['quotations.view', 'quotations.create'];
}

function tradingSourcePermissions(): array
{
    return ['trading_calculations.view', 'trading_calculations.create'];
}

function truckingSourcePermissions(): array
{
    return ['trucking_calculations.view', 'trucking_calculations.create'];
}

it('creates a draft from an accessible trading snapshot without recalculating its price', function () {
    $permissions = array_merge(quotationPermissions(), tradingSourcePermissions());
    $actor = quotationUser($permissions, 'SALES');
    $customer = quotationCustomer();
    $source = quotationTradingSource($customer, $actor);

    $this->actingAs($actor)->post(route('sales.quotations.store'), [
        'source_type' => 'trading',
        'source_id' => $source->id,
        'customer_id' => $customer->id,
        'title' => 'Draft penawaran barang',
    ])->assertRedirect();

    $quotation = Quotation::query()->firstOrFail();
    expect($quotation->status)->toBe('draft')
        ->and($quotation->customer_id)->toBe($customer->id)
        ->and($quotation->trading_calculation_id)->toBe($source->id)
        ->and($quotation->total_amount)->toBe('250000.00')
        ->and($quotation->price_snapshot['markup_percent'])->toBe('25.0000')
        ->and($quotation->source_snapshot['items_snapshot']['items'][0]['line_total'])->toBe('200000.00')
        ->and(AuditLog::query()->where('action', 'quotation.created')->count())->toBe(1);
});

it('creates a draft from a trucking snapshot and preserves its price snapshot', function () {
    $actor = quotationUser(array_merge(quotationPermissions(), truckingSourcePermissions()), 'SALES');
    $customer = quotationCustomer('Customer Trucking');
    $source = quotationTruckingSource($customer, $actor);

    $this->actingAs($actor)->post(route('sales.quotations.store'), [
        'source_type' => 'trucking',
        'source_id' => $source->id,
        'customer_id' => $customer->id,
    ])->assertRedirect();

    $quotation = Quotation::query()->firstOrFail();
    expect($quotation->trucking_calculation_id)->toBe($source->id)
        ->and($quotation->trading_calculation_id)->toBeNull()
        ->and($quotation->total_amount)->toBe('150000.00')
        ->and($quotation->price_snapshot['markup_percent'])->toBe('50.0000')
        ->and($quotation->source_snapshot['cost_breakdown_snapshot']['items'][0]['line_total'])->toBe('100000.00');
});

it('rejects a customer that differs from the source calculation customer', function () {
    $actor = quotationUser(array_merge(quotationPermissions(), tradingSourcePermissions()), 'SALES');
    $sourceCustomer = quotationCustomer('Source Customer');
    $differentCustomer = quotationCustomer('Different Customer');
    $source = quotationTradingSource($sourceCustomer, $actor);

    $this->actingAs($actor)->post(route('sales.quotations.store'), [
        'source_type' => 'trading',
        'source_id' => $source->id,
        'customer_id' => $differentCustomer->id,
    ])->assertSessionHasErrors('customer_id');

    expect(Quotation::query()->count())->toBe(0);
});

it('denies creating a quotation from another sales user source', function () {
    $permissions = array_merge(quotationPermissions(), tradingSourcePermissions());
    $owner = quotationUser($permissions, 'SALES');
    $otherSalesUser = quotationUser($permissions, 'SALES');
    $customer = quotationCustomer('Scoped Source Customer');
    $source = quotationTradingSource($customer, $owner);

    $this->actingAs($otherSalesUser)->post(route('sales.quotations.store'), [
        'source_type' => 'trading',
        'source_id' => $source->id,
        'customer_id' => $customer->id,
    ])->assertForbidden();
});

it('denies access without quotation permission and without source permission', function () {
    $noQuotationPermission = quotationUser(array_merge(tradingSourcePermissions()), 'SALES');
    $owner = quotationUser(array_merge(quotationPermissions(), tradingSourcePermissions()), 'SALES');
    $customer = quotationCustomer('Permission Customer');
    $customer = quotationCustomer('Permission Customer');
    $source = quotationTradingSource($customer, $owner);

    $this->actingAs($noQuotationPermission)->get(route('sales.quotations.index'))->assertForbidden();

    $quotationOnly = quotationUser(quotationPermissions(), 'SALES');
    $this->actingAs($quotationOnly)->post(route('sales.quotations.store'), [
        'source_type' => 'trading',
        'source_id' => $source->id,
        'customer_id' => $customer->id,
    ])->assertForbidden();
});

it('makes Quotation visible to Super Admin through its explicit role permission', function () {
    $admin = User::factory()->create(['is_active' => true]);
    $admin->roles()->attach(Role::query()->where('slug', 'super_admin')->value('id'));

    $this->actingAs($admin)->get(route('sales.quotations.index'))->assertOk();
});

it('lists with search and pagination and returns quotation detail snapshot', function () {
    $permissions = array_merge(quotationPermissions(), truckingSourcePermissions());
    $actor = quotationUser($permissions, 'SALES');
    $customer = quotationCustomer('Searchable Northwind');
    $source = quotationTruckingSource($customer, $actor);
    $this->actingAs($actor)->post(route('sales.quotations.store'), [
        'source_type' => 'trucking',
        'source_id' => $source->id,
        'customer_id' => $customer->id,
    ]);
    $quotation = Quotation::query()->firstOrFail();

    $this->actingAs($actor)->get(route('sales.quotations.index', ['search' => 'Northwind']))
        ->assertOk()->assertInertia(fn ($page) => $page->has('quotations.data', 1));
    $this->actingAs($actor)->get(route('sales.quotations.show', $quotation))
        ->assertOk()->assertInertia(fn ($page) => $page->where('quotation.status', 'draft')
        ->where('quotation.price_snapshot.total_amount', '150000.00'));
});
