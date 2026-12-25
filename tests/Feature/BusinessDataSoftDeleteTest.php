<?php

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Department;
use App\Models\FleetUnit;
use App\Models\OperationalSchedule;
use App\Models\Permission;
use App\Models\PurchaseRequest;
use App\Models\Quotation;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\TradingCalculation;
use App\Models\TruckingCalculation;
use App\Models\User;
use App\Models\VendorPurchaseOrder;
use App\Models\VendorQuotation;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config(['business_data_lifecycle.enabled' => true]);
    $this->seed(RbacSeeder::class);
});

function businessDeleteUrl(string $type, int $recordId): string
{
    return "/business-data/{$type}/{$recordId}";
}

function businessLifecycleActor(array $permissions = ['quotations.view', 'quotations.delete', 'quotations.restore']): User
{
    $role = Role::query()->where('slug', 'super_admin')->firstOrFail();
    $permissionIds = Permission::query()->whereIn('slug', $permissions)->pluck('id');
    $role->permissions()->sync($permissionIds);
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $user->roles()->attach($role->id);

    return $user;
}

function businessLifecycleQuotation(): Quotation
{
    $customer = Customer::query()->create(['name' => 'Lifecycle Customer']);
    $creator = User::factory()->create(['is_active' => true]);
    $source = TruckingCalculation::query()->create([
        'calculation_uuid' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'created_by' => $creator->id,
        'status' => 'calculated',
        'currency' => 'IDR',
        'vehicle_unit' => 'CDD 6 Roda',
        'input_snapshot' => ['vehicle_unit' => 'CDD 6 Roda'],
        'cost_breakdown_snapshot' => ['items' => []],
        'result_snapshot' => ['selling_price' => '150000.00'],
        'total_capital' => '100000.00',
        'markup_percent' => '50.0000',
        'markup_amount' => '50000.00',
        'selling_price' => '150000.00',
    ]);

    return Quotation::query()->create([
        'quotation_uuid' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'trucking_calculation_id' => $source->id,
        'created_by' => $creator->id,
        'status' => 'draft',
        'currency' => 'IDR',
        'title' => 'Lifecycle Draft',
        'customer_snapshot' => ['name' => $customer->name],
        'source_snapshot' => ['calculation_uuid' => $source->calculation_uuid],
        'price_snapshot' => ['selling_price' => '150000.00'],
        'total_amount' => '150000.00',
    ]);
}

function businessLifecycleTruckingCalculation(array $overrides = []): TruckingCalculation
{
    $creator = User::factory()->create(['is_active' => true]);

    return TruckingCalculation::query()->create(array_merge([
        'calculation_uuid' => (string) Str::uuid(),
        'created_by' => $creator->id,
        'status' => 'calculated',
        'currency' => 'IDR',
        'vehicle_unit' => 'CDD 6 Roda',
        'input_snapshot' => ['vehicle_unit' => 'CDD 6 Roda'],
        'cost_breakdown_snapshot' => ['items' => []],
        'result_snapshot' => ['selling_price' => '150000.00'],
        'total_capital' => '100000.00',
        'markup_percent' => '50.0000',
        'markup_amount' => '50000.00',
        'selling_price' => '150000.00',
    ], $overrides));
}

function businessLifecycleTradingCalculation(array $overrides = []): TradingCalculation
{
    $creator = User::factory()->create(['is_active' => true]);

    return TradingCalculation::query()->create(array_merge([
        'calculation_uuid' => (string) Str::uuid(),
        'created_by' => $creator->id,
        'transaction_name' => 'Lifecycle Trading',
        'status' => 'draft',
        'currency' => 'IDR',
        'input_snapshot' => ['items' => []],
        'items_snapshot' => ['items' => []],
        'costs_snapshot' => ['additional_costs' => []],
        'result_snapshot' => ['selling_price' => '100.00'],
        'total_capital' => '80.00',
        'markup_percent' => '25.0000',
        'markup_amount' => '20.00',
        'selling_price' => '100.00',
    ], $overrides));
}

/** @param list<string> $modules @param list<string> $permissions */
function businessLifecycleAdmin(array $modules, array $scopes, array $permissions = ['quotations.view', 'quotations.delete', 'quotations.restore']): User
{
    $role = Role::query()->where('slug', 'admin')->firstOrFail();
    $role->permissions()->syncWithoutDetaching(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'position_id' => null]);
    $user->roles()->attach($role->id);
    $user->configureModuleAccess($modules);
    $user->departmentAccessScopes()->sync($scopes);

    return $user;
}

it('rejects business record deletion requests and keeps active data and audit history unchanged', function (): void {
    $actor = businessLifecycleActor();
    $quotation = businessLifecycleQuotation();
    config(['business_data_lifecycle.enabled' => true]);

    $this->actingAs($actor)->delete(businessDeleteUrl('quotation', $quotation->id))
        ->assertNotFound();
    expect(Quotation::query()->find($quotation->id))->not->toBeNull()
        ->and(Quotation::withTrashed()->findOrFail($quotation->id)->trashed())->toBeFalse()
        ->and(AuditLog::query()->where('action', 'business_data.soft_deleted')->where('subject_id', $quotation->id)->count())->toBe(0);
    $this->actingAs($actor)->get(route('sales.quotations.index', ['view' => 'active']))
        ->assertOk()->assertInertia(fn ($page) => $page->where('quotations.total', 1));
    $this->actingAs($actor)->get(route('sales.quotations.index', ['view' => 'deleted']))
        ->assertNotFound();

    $this->actingAs($actor)->post("/business-data/quotation/{$quotation->id}/restore")->assertNotFound();
    expect(Quotation::withTrashed()->findOrFail($quotation->id)->trashed())->toBeFalse()
        ->and(AuditLog::query()->where('action', 'business_data.soft_deleted')->where('subject_id', $quotation->id)->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'business_data.restored')->where('subject_id', $quotation->id)->count())->toBe(0);
});

it('rejects guests and actors without the specific delete permission', function (): void {
    $quotation = businessLifecycleQuotation();
    $this->delete(businessDeleteUrl('quotation', $quotation->id))->assertNotFound();

    $actor = businessLifecycleActor(['quotations.restore']);
    $this->actingAs($actor)->delete(businessDeleteUrl('quotation', $quotation->id))->assertNotFound();
    expect($quotation->fresh()->trashed())->toBeFalse();

    $deleteOnly = businessLifecycleActor(['quotations.view', 'quotations.delete']);
    $deleted = businessLifecycleQuotation();
    $this->actingAs($deleteOnly)->delete(businessDeleteUrl('quotation', $deleted->id))->assertNotFound();
    $this->actingAs($deleteOnly)->post("/business-data/quotation/{$deleted->id}/restore")->assertNotFound();
    expect(Quotation::withTrashed()->findOrFail($deleted->id)->trashed())->toBeFalse();
});

it('rejects deletion when the quotation is released or already referenced', function (): void {
    $actor = businessLifecycleActor();
    $released = businessLifecycleQuotation();
    $released->forceFill(['status' => 'released', 'released_at' => now()])->save();
    $this->actingAs($actor)->delete(businessDeleteUrl('quotation', $released->id))->assertNotFound();

    $referenced = businessLifecycleQuotation();
    $referenced->forceFill(['customer_purchase_order_id' => 123])->save();
    $this->actingAs($actor)->delete(businessDeleteUrl('quotation', $referenced->id))->assertNotFound();
    expect(Quotation::query()->find($released->id))->not->toBeNull()
        ->and(Quotation::query()->find($referenced->id))->not->toBeNull();
});

it('rejects Delete and Restore requests directly for a business record', function (): void {
    $actor = businessLifecycleActor();
    $quotation = businessLifecycleQuotation();
    $this->actingAs($actor)->delete(businessDeleteUrl('quotation', $quotation->id))->assertNotFound();

    $this->actingAs($actor)->post("/business-data/quotation/{$quotation->id}/restore")->assertNotFound();
    expect(Quotation::query()->find($quotation->id))->not->toBeNull()
        ->and(Quotation::withTrashed()->findOrFail($quotation->id)->trashed())->toBeFalse();
});

it('enforces Admin module allowlist and explicit Department scope for deletion', function (): void {
    $sales = Department::query()->firstOrCreate(['code' => 'SALES'], ['name' => 'Sales & Marketing', 'is_active' => true]);
    $quotation = businessLifecycleQuotation();
    $outsideModule = businessLifecycleAdmin(['operational'], [$sales->id]);
    $this->actingAs($outsideModule)->delete(businessDeleteUrl('quotation', $quotation->id))->assertNotFound();

    $outsideDepartment = businessLifecycleAdmin(['sales'], []);
    $this->actingAs($outsideDepartment)->delete(businessDeleteUrl('quotation', $quotation->id))->assertNotFound();
    expect(Quotation::query()->find($quotation->id))->not->toBeNull();
});

it('denies record-owner scoped User deletion when the record belongs to another user', function (): void {
    $sales = Department::query()->firstOrCreate(['code' => 'SALES'], ['name' => 'Sales & Marketing', 'is_active' => true]);
    $position = $sales->positions()->create(['name' => 'Lifecycle User', 'code' => 'LIFE-'.Str::upper(Str::random(8)), 'is_active' => true]);
    $role = Role::query()->where('slug', 'user')->firstOrFail();
    $role->permissions()->syncWithoutDetaching(Permission::query()->whereIn('slug', ['quotations.view', 'quotations.delete'])->pluck('id'));
    $actor = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'position_id' => $position->id]);
    $actor->roles()->attach($role->id);
    $actor->configureModuleAccess(['sales']);
    $quotation = businessLifecycleQuotation();

    $this->actingAs($actor)->delete(businessDeleteUrl('quotation', $quotation->id))->assertNotFound();
    expect(Quotation::query()->find($quotation->id))->not->toBeNull();
});

it('keeps the feature dormant when activation is disabled', function (): void {
    config(['business_data_lifecycle.enabled' => false]);
    $actor = businessLifecycleActor();
    $quotation = businessLifecycleQuotation();

    $this->actingAs($actor)->delete(businessDeleteUrl('quotation', $quotation->id))->assertNotFound();
    expect(Quotation::query()->find($quotation->id))->not->toBeNull();
});

it('soft deletes only draft Purchase Requests and schedules through their module permissions', function (): void {
    $purchaseRequestActor = businessLifecycleActor(['purchase_requests.view', 'purchase_requests.delete', 'purchase_requests.restore']);
    $department = Department::query()->firstOrCreate(['code' => 'ACC'], ['name' => 'Accounting', 'is_active' => true]);
    $purchaseRequest = PurchaseRequest::query()->create([
        'request_uuid' => (string) Str::uuid(),
        'requester_id' => $purchaseRequestActor->id,
        'department_id' => $department->id,
        'requester_name_snapshot' => $purchaseRequestActor->name,
        'department_name_snapshot' => $department->name,
        'department_code_snapshot' => $department->code,
        'description' => 'Draft request',
        'status' => 'draft',
        'total_estimated' => '0.00',
    ]);
    $this->actingAs($purchaseRequestActor)->get(route('accounting.purchase-requests.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('purchaseRequests.data.0.canDelete', true));
    $this->actingAs($purchaseRequestActor)->delete(businessDeleteUrl('purchase-request', $purchaseRequest->id))->assertNotFound();
    expect(PurchaseRequest::withTrashed()->findOrFail($purchaseRequest->id)->trashed())->toBeFalse();
    $this->actingAs($purchaseRequestActor)->get(route('accounting.purchase-requests.index', ['view' => 'deleted']))->assertNotFound();
    $this->actingAs($purchaseRequestActor)->post("/business-data/purchase-request/{$purchaseRequest->id}/restore")->assertNotFound();
    expect(PurchaseRequest::withTrashed()->findOrFail($purchaseRequest->id)->trashed())->toBeFalse();

    $scheduleActor = businessLifecycleActor(['operational_schedules.view', 'operational_schedules.delete', 'operational_schedules.restore']);
    $customer = Customer::query()->create(['name' => 'Schedule Lifecycle Customer']);
    $unit = FleetUnit::query()->create(['unit_code' => 'LIFE-1', 'license_plate' => 'LIFE 1', 'created_by' => $scheduleActor->id]);
    $schedule = OperationalSchedule::query()->create([
        'schedule_reference' => 'SCH-LIFECYCLE-1',
        'scheduled_at' => now(),
        'customer_id' => $customer->id,
        'fleet_unit_id' => $unit->id,
        'driver_name' => 'Synthetic Driver',
        'route_description' => 'Synthetic route',
        'status' => 'draft',
        'created_by' => $scheduleActor->id,
    ]);
    $this->actingAs($scheduleActor)->delete(businessDeleteUrl('schedule', $schedule->id))->assertNotFound();
    expect(OperationalSchedule::withTrashed()->findOrFail($schedule->id)->trashed())->toBeFalse();
    $this->actingAs($scheduleActor)->get(route('operational.schedules.index', ['view' => 'deleted']))->assertNotFound();
    $this->actingAs($scheduleActor)->post("/business-data/schedule/{$schedule->id}/restore")->assertNotFound();
    expect(OperationalSchedule::withTrashed()->findOrFail($schedule->id)->trashed())->toBeFalse();
});

it('rejects Purchasing Delete requests and blocks deleted lists and Restore requests', function (): void {
    $department = Department::query()->firstOrCreate(['code' => 'PURCHASING'], ['name' => 'Purchasing', 'is_active' => true]);
    $actor = businessLifecycleAdmin(['purchasing'], [$department->id], [
        'vendor_quotations.view', 'vendor_quotations.delete', 'vendor_quotations.restore',
        'vendor_purchase_orders.view', 'vendor_purchase_orders.delete', 'vendor_purchase_orders.restore',
    ]);
    $supplier = Supplier::query()->create(['name' => 'Lifecycle Supplier', 'created_by' => $actor->id]);
    $vendorQuotation = VendorQuotation::query()->create([
        'quotation_uuid' => (string) Str::uuid(),
        'supplier_id' => $supplier->id,
        'supplier_name_snapshot' => $supplier->name,
        'quotation_date' => today(),
        'currency' => 'IDR',
        'amount' => '100000.00',
        'created_by' => $actor->id,
        'department_id' => $department->id,
        'creator_name_snapshot' => $actor->name,
        'department_name_snapshot' => $department->name,
        'department_code_snapshot' => $department->code,
        'status' => 'draft',
    ]);
    $this->actingAs($actor)->get(route('purchasing.vendor-quotations.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('quotations.data.0.canDelete', true));
    $this->actingAs($actor)->delete(businessDeleteUrl('vendor-quotation', $vendorQuotation->id))->assertNotFound();
    $this->actingAs($actor)->get(route('purchasing.vendor-quotations.index', ['view' => 'deleted']))
        ->assertNotFound();
    $this->actingAs($actor)->post("/business-data/vendor-quotation/{$vendorQuotation->id}/restore")->assertNotFound();
    expect(VendorQuotation::withTrashed()->findOrFail($vendorQuotation->id)->trashed())->toBeFalse();

    $purchaseOrder = VendorPurchaseOrder::query()->create([
        'purchase_order_uuid' => (string) Str::uuid(),
        'supplier_id' => $supplier->id,
        'supplier_name_snapshot' => $supplier->name,
        'draft_date' => today(),
        'currency' => 'IDR',
        'total_amount' => '100000.00',
        'created_by' => $actor->id,
        'department_id' => $department->id,
        'creator_name_snapshot' => $actor->name,
        'department_name_snapshot' => $department->name,
        'department_code_snapshot' => $department->code,
        'status' => 'draft',
    ]);
    $this->actingAs($actor)->get(route('purchasing.vendor-purchase-orders.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('purchaseOrders.data.0.canDelete', true));
    $this->actingAs($actor)->delete(businessDeleteUrl('vendor-po', $purchaseOrder->id))->assertNotFound();
    $this->actingAs($actor)->get(route('purchasing.vendor-purchase-orders.index', ['view' => 'deleted']))
        ->assertNotFound();
    $this->actingAs($actor)->post("/business-data/vendor-po/{$purchaseOrder->id}/restore")->assertNotFound();
    expect(VendorPurchaseOrder::withTrashed()->findOrFail($purchaseOrder->id)->trashed())->toBeFalse();
});

it('rejects Delete and Restore requests for every soft-deletable master data type', function (): void {
    $actor = businessLifecycleActor([
        'customers.view', 'customers.delete', 'customers.restore',
        'suppliers.view', 'suppliers.delete', 'suppliers.restore',
        'fleet_units.view', 'fleet_units.delete', 'fleet_units.restore',
        'trucking_calculations.view', 'trucking_calculations.delete', 'trucking_calculations.restore',
        'trading_calculations.view', 'trading_calculations.delete', 'trading_calculations.restore',
    ]);
    $records = [
        'customer' => Customer::query()->create(['name' => 'Unused Lifecycle Customer']),
        'supplier' => Supplier::query()->create(['name' => 'Unused Lifecycle Supplier', 'created_by' => $actor->id]),
        'fleet-unit' => FleetUnit::query()->create(['unit_code' => 'UNUSED-1', 'license_plate' => 'UNUSED 1', 'created_by' => $actor->id]),
        'trucking-calculation' => businessLifecycleTruckingCalculation(),
        'trading-calculation' => businessLifecycleTradingCalculation(),
    ];

    foreach ($records as $type => $record) {
        $this->actingAs($actor)->delete(businessDeleteUrl($type, $record->id))->assertNotFound();
        expect($record::withTrashed()->findOrFail($record->id)->trashed())->toBeFalse();
    }

    $this->actingAs($actor)->get(route('sales.customers.index', ['view' => 'deleted']))->assertNotFound();
    $this->actingAs($actor)->get(route('purchasing.suppliers.index', ['view' => 'deleted']))->assertNotFound();
    $this->actingAs($actor)->get(route('operational.fleet-units.index', ['view' => 'deleted']))->assertNotFound();
    $this->actingAs($actor)->get(route('sales.trucking.index', ['view' => 'deleted']))->assertNotFound();
    $this->actingAs($actor)->get(route('sales.trading.index', ['view' => 'deleted']))->assertNotFound();

    foreach ($records as $type => $record) {
        $this->actingAs($actor)->post("/business-data/{$type}/{$record->id}/restore")->assertNotFound();
        expect($record::query()->find($record->id))->not->toBeNull()
            ->and($record::withTrashed()->findOrFail($record->id)->trashed())->toBeFalse();
    }

    expect(AuditLog::query()->where('action', 'business_data.soft_deleted')->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'business_data.restored')->count())->toBe(0);
});

it('blocks deleting referenced master data and calculations used in quotation or recalculation history', function (): void {
    $actor = businessLifecycleActor([
        'customers.view', 'customers.delete', 'customers.restore',
        'suppliers.view', 'suppliers.delete', 'suppliers.restore',
        'fleet_units.view', 'fleet_units.delete', 'fleet_units.restore',
        'trucking_calculations.view', 'trucking_calculations.delete', 'trucking_calculations.restore',
        'trading_calculations.view', 'trading_calculations.delete', 'trading_calculations.restore',
    ]);

    $customer = Customer::query()->create(['name' => 'Referenced Lifecycle Customer']);
    $customerCalculation = businessLifecycleTruckingCalculation(['customer_id' => $customer->id]);
    $this->actingAs($actor)->delete(businessDeleteUrl('customer', $customer->id))->assertNotFound();

    $supplier = Supplier::query()->create(['name' => 'Referenced Lifecycle Supplier', 'created_by' => $actor->id]);
    $purchasing = Department::query()->firstOrCreate(['code' => 'PURCHASING'], ['name' => 'Purchasing', 'is_active' => true]);
    VendorQuotation::query()->create([
        'quotation_uuid' => (string) Str::uuid(), 'supplier_id' => $supplier->id,
        'supplier_name_snapshot' => $supplier->name, 'quotation_date' => today(), 'currency' => 'IDR',
        'amount' => '100.00', 'created_by' => $actor->id, 'department_id' => $purchasing->id,
        'creator_name_snapshot' => $actor->name, 'department_name_snapshot' => $purchasing->name,
        'department_code_snapshot' => $purchasing->code, 'status' => 'draft',
    ]);
    $this->actingAs($actor)->delete(businessDeleteUrl('supplier', $supplier->id))->assertNotFound();

    $fleetUnit = FleetUnit::query()->create(['unit_code' => 'USED-1', 'license_plate' => 'USED 1', 'created_by' => $actor->id]);
    $scheduleCustomer = Customer::query()->create(['name' => 'Schedule Customer']);
    OperationalSchedule::query()->create([
        'schedule_reference' => 'SCH-USED-FLEET', 'scheduled_at' => now(), 'customer_id' => $scheduleCustomer->id,
        'fleet_unit_id' => $fleetUnit->id, 'driver_name' => 'Synthetic Driver', 'route_description' => 'Synthetic route',
        'status' => 'draft', 'created_by' => $actor->id,
    ]);
    $this->actingAs($actor)->delete(businessDeleteUrl('fleet-unit', $fleetUnit->id))->assertNotFound();

    $quotation = businessLifecycleQuotation();
    $source = TruckingCalculation::query()->findOrFail($quotation->trucking_calculation_id);
    $this->actingAs($actor)->delete(businessDeleteUrl('trucking-calculation', $source->id))->assertNotFound();

    $tradingCustomer = Customer::query()->create(['name' => 'Trading Quotation Customer']);
    $tradingSource = businessLifecycleTradingCalculation(['customer_id' => $tradingCustomer->id]);
    Quotation::query()->create([
        'quotation_uuid' => (string) Str::uuid(), 'customer_id' => $tradingCustomer->id,
        'trading_calculation_id' => $tradingSource->id, 'created_by' => $actor->id,
        'status' => 'draft', 'currency' => 'IDR', 'title' => 'Trading Lifecycle Reference',
        'customer_snapshot' => ['name' => $tradingCustomer->name],
        'source_snapshot' => ['calculation_uuid' => $tradingSource->calculation_uuid],
        'price_snapshot' => ['selling_price' => '100.00'], 'total_amount' => '100.00',
    ]);
    $this->actingAs($actor)->delete(businessDeleteUrl('trading-calculation', $tradingSource->id))->assertNotFound();

    $parent = businessLifecycleTruckingCalculation();
    $child = businessLifecycleTruckingCalculation(['recalculated_from_id' => $parent->id]);
    $this->actingAs($actor)->delete(businessDeleteUrl('trucking-calculation', $parent->id))->assertNotFound();
    expect($customerCalculation->fresh()->trashed())->toBeFalse()
        ->and($source->fresh()->trashed())->toBeFalse()
        ->and($tradingSource->fresh()->trashed())->toBeFalse()
        ->and($child->fresh()->trashed())->toBeFalse();
});

it('keeps User lifecycle access denied and enforces Admin calculation Department scope', function (): void {
    $sales = Department::query()->firstOrCreate(['code' => 'SALES'], ['name' => 'Sales & Marketing', 'is_active' => true]);
    $other = Department::query()->create(['code' => 'SALES-OTHER', 'name' => 'Other Sales', 'is_active' => true]);
    $admin = businessLifecycleAdmin(['sales'], [$sales->id], [
        'trucking_calculations.view', 'trucking_calculations.delete', 'trucking_calculations.restore',
    ]);
    $outOfScope = businessLifecycleTruckingCalculation(['department_id' => $other->id]);
    $this->actingAs($admin)->delete(businessDeleteUrl('trucking-calculation', $outOfScope->id))->assertNotFound();
    expect(TruckingCalculation::withTrashed()->findOrFail($outOfScope->id)->trashed())->toBeFalse();
    $this->actingAs($admin)->get(route('sales.trucking.index', ['view' => 'deleted']))->assertNotFound();

    $position = $sales->positions()->create(['name' => 'Lifecycle User', 'code' => 'LIFE-'.Str::upper(Str::random(8)), 'is_active' => true]);
    $userRole = Role::query()->where('slug', 'user')->firstOrFail();
    $userRole->permissions()->syncWithoutDetaching(Permission::query()->whereIn('slug', ['customers.view', 'customers.delete', 'customers.restore'])->pluck('id'));
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'position_id' => $position->id]);
    $user->roles()->attach($userRole->id);
    $user->configureModuleAccess(['sales']);
    $customer = Customer::query()->create(['name' => 'User Protected Customer']);
    $this->actingAs($user)->delete(businessDeleteUrl('customer', $customer->id))->assertNotFound();
    $this->actingAs($user)->get(route('sales.customers.index', ['view' => 'deleted']))->assertNotFound();
    expect($customer->fresh()->trashed())->toBeFalse();
});

it('fails closed for Admin lifecycle deletion when Department ownership is disabled', function (): void {
    config(['business_data_lifecycle.enabled' => true, 'business_data_lifecycle.quotation_department_ownership_enabled' => false]);

    $sales = Department::query()->firstOrCreate(['code' => 'SALES'], ['name' => 'Sales & Marketing', 'is_active' => true]);
    $outside = Department::query()->create(['code' => 'SALES-OUTSIDE', 'name' => 'Outside Sales', 'is_active' => true]);
    $admin = businessLifecycleAdmin(['sales'], [$sales->id], [
        'quotations.view', 'quotations.delete', 'trucking_calculations.view', 'trucking_calculations.delete',
    ]);

    $calculation = businessLifecycleTruckingCalculation(['department_id' => $outside->id]);
    $this->actingAs($admin)
        ->delete(businessDeleteUrl('trucking-calculation', $calculation->id))
        ->assertNotFound();
    expect(TruckingCalculation::withTrashed()->findOrFail($calculation->id)->trashed())->toBeFalse();

    $salesPosition = $sales->positions()->create([
        'name' => 'Sales Creator', 'code' => 'SCOPE-'.Str::upper(Str::random(8)), 'is_active' => true,
    ]);
    $quotation = businessLifecycleQuotation();
    $quotation->creator()->update(['position_id' => $salesPosition->id]);
    $quotation->update(['department_id' => $outside->id]);

    $this->actingAs($admin)
        ->delete(businessDeleteUrl('quotation', $quotation->id))
        ->assertNotFound();
    expect(Quotation::withTrashed()->findOrFail($quotation->id)->trashed())->toBeFalse();
});
