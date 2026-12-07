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

function quotationReleasePermissions(): array
{
    return ['quotations.view', 'quotations.release'];
}

function tradingSourcePermissions(): array
{
    return ['trading_calculations.view', 'trading_calculations.create'];
}

function quotationDraft(User $creator, Customer $customer): Quotation
{
    $source = quotationTruckingSource($customer, $creator);

    return Quotation::query()->create([
        'quotation_uuid' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'trucking_calculation_id' => $source->id,
        'created_by' => $creator->id,
        'status' => 'draft',
        'currency' => 'IDR',
        'title' => 'Shared quotation',
        'customer_snapshot' => ['name' => $customer->name],
        'source_snapshot' => ['type' => 'trucking', 'calculation_uuid' => 'internal-source-uuid', 'cost_breakdown' => ['capital' => 100]],
        'price_snapshot' => ['margin' => 50],
        'total_amount' => '150.00',
    ]);
}

it('shares quotation read access only within a validated Sales department and hides internal snapshots', function () {
    $creator = quotationUser(array_merge(quotationPermissions(), quotationReleasePermissions()), 'SALES');
    $quotation = quotationDraft($creator, quotationCustomer('Shared Customer'));
    $sameDepartmentReader = quotationUser(array_merge(quotationPermissions(), quotationReleasePermissions(), ['quotations.delete', 'quotations.restore']), 'SALES');
    config(['business_data_lifecycle.enabled' => true]);

    $this->actingAs($sameDepartmentReader)->get(route('sales.quotations.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('quotations.data', 1)
            ->where('quotations.data.0.customer', 'Shared Customer')
            ->missing('quotations.data.0.source_calculation_uuid')
            ->missing('quotations.data.0.created_by'));

    $this->actingAs($sameDepartmentReader)->get(route('sales.quotations.show', $quotation))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('quotation.sensitive_details', false)
            ->where('quotation.customer', 'Shared Customer')
            ->missing('quotation.source_calculation_uuid')
            ->missing('quotation.source_snapshot')
            ->missing('quotation.price_snapshot')
            ->where('canRelease', false));
    $source = TruckingCalculation::query()->where('created_by', $creator->id)->firstOrFail();
    $this->actingAs($sameDepartmentReader)->get(route('sales.trucking.show', $source))->assertForbidden();
    $this->actingAs($sameDepartmentReader)->get(route('sales.quotations.index', ['search' => 'internal-source-uuid']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('quotations.data', 0));

    $this->actingAs($sameDepartmentReader)->post(route('sales.quotations.release', $quotation))->assertForbidden();
    expect($sameDepartmentReader->can('update', $quotation))->toBeFalse()
        ->and($sameDepartmentReader->can('delete', $quotation))->toBeFalse()
        ->and($sameDepartmentReader->can('restore', $quotation))->toBeFalse();

    $outsideDepartment = quotationUser(array_merge(quotationPermissions(), quotationReleasePermissions()), 'OPS');
    $this->actingAs($outsideDepartment)->get(route('sales.quotations.index'))->assertForbidden();
    $this->actingAs($outsideDepartment)->get(route('sales.quotations.show', $quotation))->assertForbidden();
});

it('does not share a quotation when its creator has no validated active Sales department', function () {
    $unassignedCreator = quotationUser(array_merge(quotationPermissions(), quotationReleasePermissions()));
    $quotation = quotationDraft($unassignedCreator, quotationCustomer('Unassigned Customer'));
    $salesReader = quotationUser(quotationPermissions(), 'SALES');

    $this->actingAs($salesReader)->get(route('sales.quotations.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('quotations.data', 0));
    $this->actingAs($salesReader)->get(route('sales.quotations.show', $quotation))->assertForbidden();
});

it('keeps Admin quotation visibility inside validated Sales creator records', function () {
    $unassignedCreator = quotationUser(array_merge(quotationPermissions(), quotationReleasePermissions()));
    $unassigned = quotationDraft($unassignedCreator, quotationCustomer('Unassigned Admin Customer'));
    $salesCreator = quotationUser(quotationPermissions(), 'SALES');
    $salesQuotation = quotationDraft($salesCreator, quotationCustomer('Assigned Admin Customer'));

    $sales = Department::query()->where('code', 'SALES')->firstOrFail();
    $admin = User::factory()->create(['is_active' => true]);
    $admin->roles()->attach(Role::query()->where('slug', 'admin')->firstOrFail()->id);
    $admin->configureModuleAccess(['sales']);
    $admin->departmentAccessScopes()->sync([$sales->id]);

    $this->actingAs($admin)->get(route('sales.quotations.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('quotations.data', 1)
            ->where('quotations.data.0.customer', 'Assigned Admin Customer'));
    $this->actingAs($admin)->get(route('sales.quotations.show', $unassigned))->assertForbidden();
    $this->actingAs($admin)->get(route('sales.quotations.show', $salesQuotation))->assertOk();
});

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

it('releases a trading quotation once and records actor time and the exact state transition', function () {
    $actor = quotationUser(array_merge(quotationPermissions(), tradingSourcePermissions(), ['quotations.release']), 'SALES');
    $customer = quotationCustomer('Release Trading Customer');
    $source = quotationTradingSource($customer, $actor);

    $this->actingAs($actor)->post(route('sales.quotations.store'), [
        'source_type' => 'trading',
        'source_id' => $source->id,
        'customer_id' => $customer->id,
        'title' => 'Trading release draft',
    ])->assertRedirect();

    $quotation = Quotation::query()->firstOrFail();
    expect($quotation->status)->toBe('draft');

    $this->actingAs($actor)->get(route('sales.quotations.show', $quotation))
        ->assertInertia(fn ($page) => $page->where('canRelease', true)
            ->where('quotation.status', 'draft')
            ->where('quotation.released_at', null));

    $this->actingAs($actor)->post(route('sales.quotations.release', $quotation))
        ->assertRedirect(route('sales.quotations.show', $quotation));

    $quotation->refresh();
    $this->actingAs($actor)->get(route('sales.quotations.show', $quotation))
        ->assertInertia(fn ($page) => $page->where('canRelease', true)
            ->where('quotation.status', 'released')
            ->where('quotation.released_by', $actor->name));
    $audit = AuditLog::query()->where('action', 'quotation.released')->firstOrFail();
    expect($quotation->status)->toBe('released')
        ->and($quotation->released_by)->toBe($actor->id)
        ->and($quotation->released_at)->not->toBeNull()
        ->and($audit->actor_id)->toBe($actor->id)
        ->and($audit->subject_id)->toBe($quotation->id)
        ->and($audit->old_values)->toBe(['status' => 'draft'])
        ->and($audit->new_values['quotation_id'])->toBe($quotation->id)
        ->and($audit->new_values['status'])->toBe('released')
        ->and($audit->new_values['released_at'])->toBe($quotation->released_at->toISOString());

    $countsBeforeRepeat = [
        'release_audit' => AuditLog::query()->where('action', 'quotation.released')->count(),
        'customer_pos' => DB::table('customer_purchase_orders')->count(),
        'purchase_requests' => DB::table('purchase_requests')->count(),
        'vendor_purchase_orders' => DB::table('vendor_purchase_orders')->count(),
        'schedules' => DB::table('operational_schedules')->count(),
        'customer_invoices' => DB::table('customer_invoices')->count(),
    ];
    expect($countsBeforeRepeat['customer_pos'])->toBe(0)
        ->and($countsBeforeRepeat['purchase_requests'])->toBe(0)
        ->and($countsBeforeRepeat['vendor_purchase_orders'])->toBe(0)
        ->and($countsBeforeRepeat['schedules'])->toBe(0)
        ->and($countsBeforeRepeat['customer_invoices'])->toBe(0);

    $this->actingAs($actor)->post(route('sales.quotations.release', $quotation))
        ->assertRedirect(route('sales.quotations.show', $quotation));

    expect(AuditLog::query()->where('action', 'quotation.released')->count())->toBe($countsBeforeRepeat['release_audit'])
        ->and(DB::table('customer_purchase_orders')->count())->toBe($countsBeforeRepeat['customer_pos'])
        ->and(DB::table('purchase_requests')->count())->toBe($countsBeforeRepeat['purchase_requests'])
        ->and(DB::table('vendor_purchase_orders')->count())->toBe($countsBeforeRepeat['vendor_purchase_orders'])
        ->and(DB::table('operational_schedules')->count())->toBe($countsBeforeRepeat['schedules'])
        ->and(DB::table('customer_invoices')->count())->toBe($countsBeforeRepeat['customer_invoices']);
});

it('releases a trucking quotation without changing its snapshot or creating a Customer PO', function () {
    $actor = quotationUser(array_merge(quotationPermissions(), truckingSourcePermissions(), ['quotations.release']), 'SALES');
    $customer = quotationCustomer('Release Trucking Customer');
    $source = quotationTruckingSource($customer, $actor);

    $this->actingAs($actor)->post(route('sales.quotations.store'), [
        'source_type' => 'trucking',
        'source_id' => $source->id,
        'customer_id' => $customer->id,
        'title' => 'Trucking release draft',
    ])->assertRedirect();

    $quotation = Quotation::query()->firstOrFail();
    $snapshot = $quotation->price_snapshot;
    $this->actingAs($actor)->post(route('sales.quotations.release', $quotation))->assertRedirect();

    expect($quotation->refresh()->status)->toBe('released')
        ->and($quotation->price_snapshot)->toBe($snapshot)
        ->and(DB::table('customer_purchase_orders')->count())->toBe(0)
        ->and(DB::table('customer_purchase_order_quotation')->count())->toBe(0);
});

it('denies release without the dedicated permission and outside the existing Sales ownership scope', function () {
    $owner = quotationUser(array_merge(quotationPermissions(), tradingSourcePermissions(), ['quotations.release']), 'SALES');
    $customer = quotationCustomer('Scoped Release Customer');
    $source = quotationTradingSource($customer, $owner);

    $this->actingAs($owner)->post(route('sales.quotations.store'), [
        'source_type' => 'trading', 'source_id' => $source->id, 'customer_id' => $customer->id,
    ])->assertRedirect();
    $quotation = Quotation::query()->firstOrFail();

    $withoutRelease = quotationUser(array_merge(quotationPermissions(), tradingSourcePermissions()), 'SALES');
    $withoutReleaseSource = quotationTradingSource($customer, $withoutRelease);
    $this->actingAs($withoutRelease)->post(route('sales.quotations.store'), [
        'source_type' => 'trading',
        'source_id' => $withoutReleaseSource->id,
        'customer_id' => $customer->id,
    ])->assertRedirect();
    $withoutReleaseQuotation = Quotation::query()->where('created_by', $withoutRelease->id)->firstOrFail();
    $this->actingAs($withoutRelease)->get(route('sales.quotations.show', $withoutReleaseQuotation))
        ->assertInertia(fn ($page) => $page->where('canRelease', false));
    $this->actingAs($withoutRelease)->post(route('sales.quotations.release', $withoutReleaseQuotation))->assertForbidden();

    $wrongDepartment = quotationUser(quotationReleasePermissions(), 'OPS');
    $this->actingAs($wrongDepartment)->post(route('sales.quotations.release', $quotation))->assertForbidden();

    $otherSalesUser = quotationUser(quotationReleasePermissions(), 'SALES');
    $this->actingAs($otherSalesUser)->post(route('sales.quotations.release', $quotation))->assertForbidden();

    expect($quotation->refresh()->status)->toBe('draft')
        ->and(AuditLog::query()->where('action', 'quotation.released')->count())->toBe(0);
});

it('requires an explicit release grant for Super Admin as well', function () {
    $owner = quotationUser(array_merge(quotationPermissions(), tradingSourcePermissions(), ['quotations.release']), 'SALES');
    $customer = quotationCustomer('Super Admin Release Scope');
    $source = quotationTradingSource($customer, $owner);
    $this->actingAs($owner)->post(route('sales.quotations.store'), [
        'source_type' => 'trading', 'source_id' => $source->id, 'customer_id' => $customer->id,
    ])->assertRedirect();
    $quotation = Quotation::query()->firstOrFail();

    $superAdmin = User::factory()->create(['is_active' => true]);
    $role = Role::query()->where('slug', 'super_admin')->firstOrFail();
    $superAdmin->roles()->attach($role->id);
    $role->permissions()->detach(Permission::query()->where('slug', 'quotations.release')->value('id'));

    $this->actingAs($superAdmin)
        ->post(route('sales.quotations.release', $quotation))
        ->assertForbidden();

    expect($quotation->refresh()->status)->toBe('draft')
        ->and(AuditLog::query()->where('action', 'quotation.released')->count())->toBe(0);
});

it('rejects release of a quotation in a state other than draft without auditing', function () {
    $actor = quotationUser(array_merge(quotationPermissions(), ['quotations.release']), 'SALES');
    $customer = quotationCustomer('Invalid State Customer');
    $source = quotationTruckingSource($customer, $actor);
    $quotation = Quotation::query()->create([
        'quotation_uuid' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'trading_calculation_id' => null,
        'trucking_calculation_id' => $source->id,
        'created_by' => $actor->id,
        'status' => 'sent',
        'currency' => 'IDR',
        'customer_snapshot' => ['customer_id' => $customer->id, 'name' => $customer->name],
        'source_snapshot' => ['type' => 'trucking', 'calculation_uuid' => (string) Str::uuid()],
        'price_snapshot' => ['total_amount' => '100.00'],
        'total_amount' => '100.00',
    ]);

    $this->actingAs($actor)
        ->from(route('sales.quotations.show', $quotation))
        ->post(route('sales.quotations.release', $quotation))
        ->assertRedirect(route('sales.quotations.show', $quotation))
        ->assertSessionHasErrors('quotation');

    expect($quotation->refresh()->status)->toBe('sent')
        ->and($quotation->released_at)->toBeNull()
        ->and(AuditLog::query()->where('action', 'quotation.released')->count())->toBe(0);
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
