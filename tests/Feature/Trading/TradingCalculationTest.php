<?php

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Permission;
use App\Models\Role;
use App\Models\TradingCalculation;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Database\QueryException;

beforeEach(function () {
    $this->seed(RbacSeeder::class);
});

function tradingAdmin(): User
{
    $user = User::factory()->create(['is_active' => true]);
    $roleId = Role::query()->where('slug', 'super_admin')->value('id');
    $user->roles()->attach($roleId);
    $user->roles()->where('slug', 'super_admin')->firstOrFail()->permissions()->syncWithoutDetaching(
        Permission::query()->whereIn('slug', ['trading_calculations.view', 'trading_calculations.create'])->pluck('id')
    );

    return $user;
}

function tradingInput(array $overrides = [], ?User $actor = null): array
{
    $input = [
        'transaction_name' => 'Pengadaan bahan kantor',
        'items' => [
            ['name' => 'Kertas A4', 'description' => '80 gsm', 'quantity' => '2', 'unit' => 'rim', 'capital_price' => '100000.00'],
            ['name' => 'Tinta Printer', 'quantity' => '1.5', 'unit' => 'unit', 'capital_price' => '50000.00'],
        ],
        'additional_costs' => [
            ['code' => 'shipping', 'label' => 'Pengiriman', 'amount' => '10000.00'],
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

it('calculates precise capital and default markup once and stores snapshots with audit', function () {
    $actor = tradingAdmin();
    $this->actingAs($actor)->post(route('sales.trading.store'), tradingInput())
        ->assertRedirect(route('sales.trading.show', TradingCalculation::query()->firstOrFail()));

    $calculation = TradingCalculation::query()->firstOrFail();
    expect($calculation->total_capital)->toBe('285000.00')
        ->and($calculation->markup_percent)->toBe('25.0000')
        ->and($calculation->markup_amount)->toBe('71250.00')
        ->and($calculation->selling_price)->toBe('356250.00')
        ->and($calculation->items_snapshot['items'])->toHaveCount(2)
        ->and($calculation->costs_snapshot['additional_costs'])->toHaveCount(1)
        ->and($calculation->status)->toBe('draft')
        ->and(AuditLog::query()->where('action', 'trading_calculation.created')->count())->toBe(1);
});

it('stores explicit Department ownership on new Trading calculations without changing calculation snapshots', function () {
    config(['business_data_lifecycle.quotation_department_ownership_enabled' => true]);
    $sales = Department::query()->create(['name' => 'Sales & Marketing', 'code' => 'SALES', 'is_active' => true]);
    $actor = tradingAdmin();
    $input = tradingInput(['department_id' => $sales->id]);

    $this->actingAs($actor)->post(route('sales.trading.store'), $input)->assertRedirect();
    $calculation = TradingCalculation::query()->firstOrFail();
    expect((int) $calculation->department_id)->toBe((int) $sales->id)
        ->and($calculation->total_capital)->toBe('285000.00')
        ->and($calculation->selling_price)->toBe('356250.00');
});

it('creates a new immutable snapshot when recalculating', function () {
    $actor = tradingAdmin();
    $this->actingAs($actor)->post(route('sales.trading.store'), tradingInput());
    $original = TradingCalculation::query()->firstOrFail();
    $payload = tradingInput(['transaction_name' => 'Harga diperbarui']);
    $payload['items'] = [['name' => 'Kertas A4', 'quantity' => '1', 'unit' => 'rim', 'capital_price' => '200000.00']];
    $payload['additional_costs'] = [];

    $this->post(route('sales.trading.recalculate', $original), $payload)->assertRedirect();
    $original->refresh();
    $recalculation = TradingCalculation::query()->where('id', '!=', $original->id)->firstOrFail();
    expect($original->transaction_name)->toBe('Pengadaan bahan kantor')
        ->and($original->selling_price)->toBe('356250.00')
        ->and($recalculation->selling_price)->toBe('250000.00')
        ->and($recalculation->recalculated_from_id)->toBe($original->id)
        ->and(AuditLog::query()->where('action', 'trading_calculation.recalculated')->count())->toBe(1);
});

it('blocks updates and deletes of stored snapshots at the database level', function () {
    $actor = tradingAdmin();
    $this->actingAs($actor)->post(route('sales.trading.store'), tradingInput());
    $calculation = TradingCalculation::query()->firstOrFail();

    expect(fn () => $calculation->update(['transaction_name' => 'Changed']))->toThrow(QueryException::class);
    expect(fn () => $calculation->delete())->toThrow(QueryException::class);
});

it('supports search and pagination within the creator scope', function () {
    $actor = tradingAdmin();
    $this->actingAs($actor)->post(route('sales.trading.store'), tradingInput());
    $this->actingAs($actor)->get(route('sales.trading.index', ['search' => 'bahan']))
        ->assertOk()->assertInertia(fn ($page) => $page->has('calculations.data', 1)->where('filters.search', 'bahan'));
    $this->actingAs($actor)->get(route('sales.trading.index', ['search' => 'not found']))
        ->assertOk()->assertInertia(fn ($page) => $page->has('calculations.data', 0));
});

it('makes Trading visible to Super Admin through its explicit role permission', function () {
    $user = User::factory()->create(['is_active' => true]);
    $user->roles()->attach(Role::query()->where('slug', 'super_admin')->value('id'));

    $this->actingAs($user)->get(route('sales.trading.index'))->assertOk();
});

it('scopes sales access and provides status labels without approval transitions', function () {
    $department = Department::query()->create(['name' => 'Sales & Marketing', 'code' => 'SALES', 'is_active' => true]);
    $position = $department->positions()->create(['name' => 'Sales Staff', 'code' => 'SALES-STAFF', 'is_active' => true]);
    $role = Role::query()->create(['name' => 'Trading Sales', 'slug' => 'trading_sales']);
    $role->permissions()->sync(Permission::query()->whereIn('slug', ['trading_calculations.view', 'trading_calculations.create'])->pluck('id'));
    $first = User::factory()->create(['is_active' => true, 'position_id' => $position->id]);
    $second = User::factory()->create(['is_active' => true, 'position_id' => $position->id]);
    $first->roles()->attach($role->id);
    $second->roles()->attach($role->id);
    $this->actingAs($first)->post(route('sales.trading.store'), tradingInput());
    $calculation = TradingCalculation::query()->firstOrFail();

    $this->actingAs($second)->get(route('sales.trading.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->has('calculations.data', 0)
            ->where('statuses.draft', 'Draft')
            ->where('statuses.ready_for_review', 'Siap Ditinjau')
            ->where('statuses.approved', 'Disetujui')
            ->where('statuses.revision_required', 'Perlu Revisi'));
    $this->actingAs($second)->get(route('sales.trading.show', $calculation))->assertForbidden();
    expect(collect(app('router')->getRoutes()->getRoutes())->pluck('uri')->contains(fn (string $uri): bool => str_starts_with($uri, 'sales/') && str_contains($uri, 'approve')))->toBeFalse();
});

it('rejects malformed money and does not accept client supplied status', function () {
    $actor = tradingAdmin();
    $payload = tradingInput([], $actor);
    $payload['items'][0]['capital_price'] = '1e6';
    $payload['status'] = 'approved';

    $this->actingAs($actor)->from('/sales/trading')->post(route('sales.trading.store'), $payload)
        ->assertSessionHasErrors('items.0.capital_price');
    expect(TradingCalculation::query()->count())->toBe(0);
});

it('returns field validation for a valid payload whose line product exceeds precise integer range', function () {
    $actor = tradingAdmin();
    $payload = tradingInput([], $actor);
    $payload['items'][0]['quantity'] = '1000000';
    $payload['items'][0]['capital_price'] = '9999999999.99';

    $this->actingAs($actor)->from('/sales/trading')->post(route('sales.trading.store'), $payload)
        ->assertSessionHasErrors('items.0.quantity');

    expect(TradingCalculation::query()->count())->toBe(0);
});

it('handles zero and half-cent rounding exactly and rejects negative capital prices', function () {
    $actor = tradingAdmin();
    $roundedPayload = tradingInput([], $actor);
    $roundedPayload['items'] = [['name' => 'Barang kecil', 'quantity' => '2', 'unit' => 'pcs', 'capital_price' => '0.01']];
    $roundedPayload['additional_costs'] = [];

    $this->actingAs($actor)->post(route('sales.trading.store'), $roundedPayload)->assertRedirect();
    $rounded = TradingCalculation::query()->firstOrFail();
    expect($rounded->total_capital)->toBe('0.02')
        ->and($rounded->markup_amount)->toBe('0.01')
        ->and($rounded->selling_price)->toBe('0.03');

    $zeroPayload = tradingInput([], $actor);
    $zeroPayload['items'] = [['name' => 'Barang nol', 'quantity' => '1', 'unit' => 'pcs', 'capital_price' => '0.00']];
    $zeroPayload['additional_costs'] = [];
    $this->actingAs($actor)->post(route('sales.trading.store'), $zeroPayload)->assertRedirect();
    expect(TradingCalculation::query()->count())->toBe(2)
        ->and(TradingCalculation::query()->latest('id')->firstOrFail()->selling_price)->toBe('0.00');

    $negativePayload = tradingInput([], $actor);
    $negativePayload['items'] = [['name' => 'Invalid', 'quantity' => '1', 'unit' => 'pcs', 'capital_price' => '-0.01']];
    $this->actingAs($actor)->from('/sales/trading')->post(route('sales.trading.store'), $negativePayload)
        ->assertSessionHasErrors('items.0.capital_price');
});
