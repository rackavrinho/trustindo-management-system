<?php

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Models\VendorInvoice;
use App\Models\VendorPurchaseOrder;
use App\Models\VendorQuotation;
use App\Services\VendorPurchaseOrderService;
use Database\Seeders\RbacSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RbacSeeder::class);
});

function vendorPurchaseOrderActor(array $permissions, string $department = 'PURCHASING', bool $superAdmin = false): User
{
    $dept = Department::query()->firstOrCreate(['code' => $department], ['name' => $department, 'is_active' => true]);
    $position = $dept->positions()->create(['name' => 'PO draft user', 'code' => 'VPO-'.Str::random(8), 'is_active' => true]);
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'position_id' => $position->id]);
    $role = $superAdmin
        ? Role::query()->where('slug', 'super_admin')->firstOrFail()
        : Role::query()->create(['name' => 'PO draft role '.Str::random(5), 'slug' => 'vpo_'.Str::lower(Str::random(12))]);
    $role->permissions()->syncWithoutDetaching(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
    $user->roles()->attach($role->id);

    return $user;
}

function vendorPurchaseOrderSupplier(string $name = 'PT Mitra PO'): Supplier
{
    $creator = User::factory()->create(['is_active' => true]);

    return Supplier::query()->create(['name' => $name, 'created_by' => $creator->id]);
}

function vendorPurchaseOrderQuotation(Supplier $supplier, User $creator, string $reference = 'QTN-01'): VendorQuotation
{
    $department = $creator->position()->firstOrFail()->department()->firstOrFail();

    return VendorQuotation::query()->create([
        'quotation_uuid' => (string) Str::uuid(),
        'supplier_id' => $supplier->id,
        'supplier_name_snapshot' => $supplier->name,
        'vendor_reference_number' => $reference,
        'quotation_date' => '2026-11-10',
        'currency' => 'USD',
        'amount' => '999999.99',
        'created_by' => $creator->id,
        'department_id' => $department->id,
        'creator_name_snapshot' => $creator->name,
        'department_name_snapshot' => $department->name,
        'department_code_snapshot' => $department->code,
        'status' => 'draft',
    ]);
}

function vendorPurchaseOrderPermissions(): array
{
    return ['suppliers.view', 'vendor_purchase_orders.view', 'vendor_purchase_orders.create'];
}

function vendorPurchaseOrderPayload(Supplier $supplier, array $overrides = []): array
{
    return array_replace([
        'supplier_id' => $supplier->id,
        'draft_date' => '2026-11-10',
        'currency' => 'IDR',
        'notes' => 'Draft kebutuhan internal',
        'total_amount' => '0.01',
        'items' => [
            ['description' => 'Barang A', 'quantity' => '1.234', 'unit' => 'pcs', 'unit_price' => '0.10', 'line_total' => '999999.99'],
            ['description' => 'Jasa B', 'quantity' => '2.000', 'unit' => 'jam', 'unit_price' => '10.00', 'line_total' => '0.01'],
        ],
    ], $overrides);
}

function unassignedVendorPurchaseOrderActor(array $permissions, bool $configured = false, array $modules = ['purchasing']): User
{
    $role = Role::query()->create(['name' => 'Unassigned PO role '.Str::random(6), 'slug' => 'unassigned_po_'.Str::lower(Str::random(12))]);
    $permissionIds = collect($permissions)->map(fn (string $slug) => Permission::query()->firstOrCreate(
        ['slug' => $slug],
        ['name' => $slug, 'module' => str_starts_with($slug, 'suppliers.') ? 'purchasing' : 'vendor_purchase_orders'],
    )->getKey());
    $role->permissions()->sync($permissionIds);
    $user = User::factory()->create([
        'is_active' => true,
        'email_verified_at' => now(),
        'position_id' => null,
        'module_access_configured' => $configured,
    ]);
    $user->roles()->attach($role->getKey());
    if ($configured) {
        $user->configureModuleAccess($modules);
    }

    return $user;
}

it('creates draft with server-calculated precise totals and limited audit metadata', function () {
    $actor = vendorPurchaseOrderActor([...vendorPurchaseOrderPermissions(), 'vendor_quotations.view']);
    $supplier = vendorPurchaseOrderSupplier();
    $quotation = vendorPurchaseOrderQuotation($supplier, $actor);
    $this->actingAs($actor)->post(route('purchasing.vendor-purchase-orders.store'), vendorPurchaseOrderPayload($supplier, [
        'vendor_quotation_id' => $quotation->id,
    ]))->assertRedirect();

    $purchaseOrder = VendorPurchaseOrder::query()->with('items')->firstOrFail();
    $audit = AuditLog::query()->where('action', 'vendor_purchase_order.draft_created')->firstOrFail();
    expect($purchaseOrder->status)->toBe('draft')
        ->and($purchaseOrder->purchase_order_uuid)->not->toBeEmpty()
        ->and($purchaseOrder->supplier_name_snapshot)->toBe($supplier->name)
        ->and($purchaseOrder->vendor_quotation_id)->toBe($quotation->id)
        ->and($purchaseOrder->vendor_quotation_reference_snapshot)->toBe('QTN-01')
        ->and($purchaseOrder->currency)->toBe('IDR')
        ->and($purchaseOrder->total_amount)->toBe('20.12')
        ->and($purchaseOrder->items[0]->line_total)->toBe('0.12')
        ->and($purchaseOrder->items[1]->line_total)->toBe('20.00')
        ->and($audit->new_values)->toHaveKeys(['purchase_order_uuid', 'supplier_id', 'vendor_quotation_id', 'item_count', 'status'])
        ->and($audit->new_values)->not->toHaveKey('total_amount')
        ->and($audit->new_values)->not->toHaveKey('items');
});

it('lists searches paginates and restricts detail to the creator', function () {
    $owner = vendorPurchaseOrderActor(vendorPurchaseOrderPermissions());
    $other = vendorPurchaseOrderActor(vendorPurchaseOrderPermissions());
    for ($index = 0; $index < 12; $index++) {
        $supplier = vendorPurchaseOrderSupplier('Mitra '.$index);
        app(VendorPurchaseOrderService::class)->createDraft(vendorPurchaseOrderPayload($supplier, [
            'notes' => 'Draft ref '.$index,
        ]), $owner);
    }
    $this->actingAs($owner)->get(route('purchasing.vendor-purchase-orders.index', ['search' => 'Mitra 1']))
        ->assertOk()->assertInertia(fn ($page) => $page->component('purchasing/vendor-purchase-orders/index')->where('purchaseOrders.total', 3));
    $this->actingAs($owner)->get(route('purchasing.vendor-purchase-orders.index', ['page' => 2]))
        ->assertOk()->assertInertia(fn ($page) => $page->where('purchaseOrders.current_page', 2)->where('purchaseOrders.last_page', 2));
    $purchaseOrder = VendorPurchaseOrder::query()->where('created_by', $owner->id)->firstOrFail();
    $this->actingAs($owner)->get(route('purchasing.vendor-purchase-orders.show', $purchaseOrder))->assertOk()
        ->assertInertia(fn ($page) => $page->where('purchaseOrder.total_amount', '20.12')->has('purchaseOrder.items', 2));
    $this->actingAs($other)->get(route('purchasing.vendor-purchase-orders.show', $purchaseOrder))->assertForbidden();
    $this->actingAs($other)->get(route('purchasing.vendor-purchase-orders.index'))->assertInertia(fn ($page) => $page->where('purchaseOrders.total', 0));
});

it('requires explicit permissions active user and active Purchasing department', function () {
    $supplier = vendorPurchaseOrderSupplier();
    $wrongDepartment = vendorPurchaseOrderActor(vendorPurchaseOrderPermissions(), 'OPS');
    $this->actingAs($wrongDepartment)->get(route('purchasing.vendor-purchase-orders.index'))->assertForbidden();
    $this->actingAs($wrongDepartment)->post(route('purchasing.vendor-purchase-orders.store'), vendorPurchaseOrderPayload($supplier))->assertForbidden();

    $noPermission = vendorPurchaseOrderActor(['suppliers.view']);
    $this->actingAs($noPermission)->get(route('purchasing.vendor-purchase-orders.index'))->assertForbidden();

    $inactive = vendorPurchaseOrderActor(vendorPurchaseOrderPermissions());
    $inactive->forceFill(['is_active' => false])->save();
    $this->actingAs($inactive)->get(route('purchasing.vendor-purchase-orders.index'))->assertRedirect(route('login'));

    $inactiveDepartment = vendorPurchaseOrderActor(vendorPurchaseOrderPermissions());
    $inactiveDepartment->position->department->forceFill(['is_active' => false])->save();
    $this->actingAs($inactiveDepartment)->get(route('purchasing.vendor-purchase-orders.index'))->assertForbidden();
});

it('assigns explicit PO permissions to Super Admin without bypassing their permission checks', function () {
    $adminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();
    $permissions = Permission::query()->whereIn('slug', ['vendor_purchase_orders.view', 'vendor_purchase_orders.create'])->pluck('id');
    expect($adminRole->permissions()->whereIn('permissions.id', $permissions)->count())->toBe(2);
    $adminWithoutPermission = vendorPurchaseOrderActor(['suppliers.view'], 'OPS', true);
    $adminRole->permissions()->detach($permissions);
    $this->actingAs($adminWithoutPermission)->get(route('purchasing.vendor-purchase-orders.index'))->assertForbidden();

    $adminRole->permissions()->attach($permissions);
    $admin = vendorPurchaseOrderActor(['suppliers.view'], 'OPS', true);
    $this->actingAs($admin)->get(route('purchasing.vendor-purchase-orders.index'))->assertOk();
});

it('requires both create and explicit department assignment for an unassigned account', function () {
    $actor = unassignedVendorPurchaseOrderActor(['suppliers.view', 'vendor_purchase_orders.view', 'vendor_purchase_orders.create']);
    expect($actor->can('create', VendorPurchaseOrder::class))->toBeFalse();
    $this->actingAs($actor)->get(route('purchasing.vendor-purchase-orders.create'))->assertForbidden();

    $assignmentOnly = unassignedVendorPurchaseOrderActor(['suppliers.view', 'vendor_purchase_orders.view', 'vendor_purchase_orders.assign_department']);
    expect($assignmentOnly->can('create', VendorPurchaseOrder::class))->toBeFalse();
    $this->actingAs($assignmentOnly)->get(route('purchasing.vendor-purchase-orders.create'))->assertForbidden();

    $adminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();
    $admin = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'position_id' => null]);
    $admin->roles()->attach($adminRole->id);
    expect($admin->can('create', VendorPurchaseOrder::class))->toBeFalse();
    $this->actingAs($admin)->get(route('purchasing.vendor-purchase-orders.create'))->assertForbidden();
});

it('allows explicitly scoped PO draft creation for an unassigned user with both permissions', function () {
    Department::query()->firstOrCreate(['code' => 'PURCHASING'], ['name' => 'Purchasing', 'is_active' => true]);
    $actor = unassignedVendorPurchaseOrderActor([
        'suppliers.view', 'vendor_purchase_orders.view', 'vendor_purchase_orders.create', 'vendor_purchase_orders.assign_department', 'vendor_purchase_orders.release',
    ]);
    $department = Department::query()->where('code', 'PURCHASING')->firstOrFail();
    $supplier = vendorPurchaseOrderSupplier('Explicit Purchasing Supplier');

    $this->actingAs($actor)->get(route('purchasing.vendor-purchase-orders.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('departmentAssignmentRequired', true)->has('departments', 1));
    $this->actingAs($actor)->post(route('purchasing.vendor-purchase-orders.store'), vendorPurchaseOrderPayload($supplier, [
        'department_id' => $department->id,
    ]))->assertRedirect();

    $purchaseOrder = VendorPurchaseOrder::query()->firstOrFail();
    $audit = AuditLog::query()->where('action', 'vendor_purchase_order.draft_created')->firstOrFail();
    expect($purchaseOrder->status)->toBe('draft')
        ->and($purchaseOrder->department_id)->toBe($department->id)
        ->and($purchaseOrder->department_name_snapshot)->toBe($department->name)
        ->and($purchaseOrder->created_by)->toBe($actor->id)
        ->and($audit->actor_id)->toBe($actor->id)
        ->and($audit->new_values['department_id'])->toBe($department->id);
    $this->actingAs($actor)->get(route('purchasing.vendor-purchase-orders.show', $purchaseOrder))->assertOk();
    $this->actingAs($actor)->get(route('purchasing.vendor-purchase-orders.index'))
        ->assertOk()->assertInertia(fn ($page) => $page->where('purchaseOrders.total', 1));
    $this->actingAs($actor)->get(route('purchasing.suppliers.index'))->assertForbidden();
    expect($actor->can('release', $purchaseOrder))->toBeFalse();
});

it('rejects inactive or out-of-scope Department assignments and does not accept department spoofing from assigned users', function () {
    Department::query()->firstOrCreate(['code' => 'PURCHASING'], ['name' => 'Purchasing', 'is_active' => true]);
    $actor = unassignedVendorPurchaseOrderActor([
        'suppliers.view', 'vendor_purchase_orders.view', 'vendor_purchase_orders.create', 'vendor_purchase_orders.assign_department',
    ]);
    $supplier = vendorPurchaseOrderSupplier('Department Validation Supplier');
    $purchasing = Department::query()->where('code', 'PURCHASING')->firstOrFail();
    $other = Department::query()->create(['code' => 'OPS', 'name' => 'Operational', 'is_active' => true]);
    $inactive = Department::query()->create(['code' => 'INACTIVE', 'name' => 'Inactive', 'is_active' => false]);

    foreach ([$other->id, $inactive->id, 999999] as $departmentId) {
        $this->actingAs($actor)->from(route('purchasing.vendor-purchase-orders.create'))
            ->post(route('purchasing.vendor-purchase-orders.store'), vendorPurchaseOrderPayload($supplier, ['department_id' => $departmentId]))
            ->assertSessionHasErrors('department_id');
    }

    $assigned = vendorPurchaseOrderActor(vendorPurchaseOrderPermissions());
    $this->actingAs($assigned)->from(route('purchasing.vendor-purchase-orders.create'))
        ->post(route('purchasing.vendor-purchase-orders.store'), vendorPurchaseOrderPayload($supplier, ['department_id' => $other->id]))
        ->assertSessionHasErrors('department_id');
    expect(VendorPurchaseOrder::query()->count())->toBe(0)->and($purchasing->is_active)->toBeTrue();
});

it('keeps explicit department assignment subject to the effective Purchasing module allowlist', function () {
    $actor = unassignedVendorPurchaseOrderActor([
        'suppliers.view', 'vendor_purchase_orders.view', 'vendor_purchase_orders.create', 'vendor_purchase_orders.assign_department',
    ], true, ['accounting']);

    expect($actor->hasPermission('vendor_purchase_orders.create'))->toBeFalse()
        ->and($actor->hasPermission('vendor_purchase_orders.assign_department'))->toBeFalse();
    $this->actingAs($actor)->get(route('purchasing.vendor-purchase-orders.create'))->assertForbidden();
});

it('registers department assignment permission without automatically granting it to existing roles', function () {
    foreach (['vendor_purchase_orders.assign_department'] as $slug) {
        expect(Permission::query()->where('slug', $slug)->value('module'))->toBe('vendor_purchase_orders')
            ->and(config('module_access.permission_modules')[$slug])->toBe('purchasing');
    }
    $role = Role::query()->where('slug', 'super_admin')->firstOrFail();
    expect($role->permissions()->where('slug', 'vendor_purchase_orders.assign_department')->exists())->toBeFalse();
});

it('accepts a quotation only when the user can view it and supplier matches', function () {
    $supplier = vendorPurchaseOrderSupplier('Supplier Satu');
    $otherSupplier = vendorPurchaseOrderSupplier('Supplier Dua');
    $owner = vendorPurchaseOrderActor([...vendorPurchaseOrderPermissions(), 'vendor_quotations.view']);
    $quotation = vendorPurchaseOrderQuotation($supplier, $owner);
    $this->actingAs($owner)->post(route('purchasing.vendor-purchase-orders.store'), vendorPurchaseOrderPayload($otherSupplier, [
        'vendor_quotation_id' => $quotation->id,
    ]))->assertUnprocessable();

    $otherOwner = vendorPurchaseOrderActor([...vendorPurchaseOrderPermissions(), 'vendor_quotations.view']);
    $foreignQuotation = vendorPurchaseOrderQuotation($supplier, $otherOwner, 'FOREIGN-01');
    $this->actingAs($owner)->post(route('purchasing.vendor-purchase-orders.store'), vendorPurchaseOrderPayload($supplier, [
        'vendor_quotation_id' => $foreignQuotation->id,
    ]))->assertForbidden();

    $this->actingAs($owner)->post(route('purchasing.vendor-purchase-orders.store'), vendorPurchaseOrderPayload($supplier, [
        'vendor_quotation_id' => 999999,
    ]))->assertSessionHasErrors('vendor_quotation_id');
    expect(VendorPurchaseOrder::query()->count())->toBe(0);
});

it('validates supplier currency dates and each required item value', function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    $actor = vendorPurchaseOrderActor(vendorPurchaseOrderPermissions());
    $supplier = vendorPurchaseOrderSupplier();
    foreach ([
        ['supplier_id' => 999999],
        ['draft_date' => '10-11-2026'],
        ['currency' => 'idr'],
        ['currency' => 'US'],
        ['items' => []],
        ['items' => [['description' => '', 'quantity' => '1', 'unit' => 'pcs', 'unit_price' => '1.00']]],
        ['items' => [['description' => 'A', 'quantity' => '0', 'unit' => 'pcs', 'unit_price' => '1.00']]],
        ['items' => [['description' => 'A', 'quantity' => '1.0001', 'unit' => 'pcs', 'unit_price' => '1.00']]],
        ['items' => [['description' => 'A', 'quantity' => '1', 'unit' => 'pcs', 'unit_price' => '0']]],
        ['items' => [['description' => 'A', 'quantity' => '1', 'unit' => 'pcs', 'unit_price' => '1.001']]],
        ['items' => [['description' => 'A', 'quantity' => '0.001', 'unit' => 'pcs', 'unit_price' => '0.01']]],
    ] as $invalid) {
        $this->actingAs($actor)->from(route('purchasing.vendor-purchase-orders.create'))
            ->post(route('purchasing.vendor-purchase-orders.store'), vendorPurchaseOrderPayload($supplier, $invalid))
            ->assertSessionHasErrors();
    }
    expect(VendorPurchaseOrder::query()->count())->toBe(0);
});

it('enforces draft and positive quantity price and total database constraints', function () {
    $actor = vendorPurchaseOrderActor(vendorPurchaseOrderPermissions());
    $supplier = vendorPurchaseOrderSupplier();
    $this->actingAs($actor)->post(route('purchasing.vendor-purchase-orders.store'), vendorPurchaseOrderPayload($supplier))->assertRedirect();
    $purchaseOrder = VendorPurchaseOrder::query()->firstOrFail();
    $item = $purchaseOrder->items()->firstOrFail();
    expect(fn () => DB::transaction(fn () => $purchaseOrder->newQuery()->whereKey($purchaseOrder->id)->update(['status' => 'issued'])))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => $item->newQuery()->whereKey($item->id)->update(['quantity' => 0])))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => $item->newQuery()->whereKey($item->id)->update(['unit_price' => 0])))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => $purchaseOrder->newQuery()->whereKey($purchaseOrder->id)->update(['total_amount' => 0])))->toThrow(QueryException::class);
});

it('releases an owned draft once with actor timestamp and audit without creating invoices', function () {
    $actor = vendorPurchaseOrderActor([...vendorPurchaseOrderPermissions(), 'vendor_purchase_orders.release']);
    $supplier = vendorPurchaseOrderSupplier('Release Supplier');
    $this->actingAs($actor)->post(route('purchasing.vendor-purchase-orders.store'), vendorPurchaseOrderPayload($supplier))->assertRedirect();
    $purchaseOrder = VendorPurchaseOrder::query()->firstOrFail();
    $invoiceCount = VendorInvoice::query()->count();

    $this->actingAs($actor)->get(route('purchasing.vendor-purchase-orders.show', $purchaseOrder))
        ->assertInertia(fn ($page) => $page->where('canRelease', true)->where('purchaseOrder.status', 'draft'));
    $this->actingAs($actor)->post(route('purchasing.vendor-purchase-orders.release', $purchaseOrder))
        ->assertRedirect(route('purchasing.vendor-purchase-orders.show', $purchaseOrder));

    $purchaseOrder->refresh();
    $audit = AuditLog::query()->where('action', 'vendor_purchase_order.released')->firstOrFail();
    expect($purchaseOrder->status)->toBe('released')
        ->and($purchaseOrder->released_by)->toBe($actor->id)
        ->and($purchaseOrder->released_at)->not->toBeNull()
        ->and($audit->actor_id)->toBe($actor->id)
        ->and($audit->subject_id)->toBe($purchaseOrder->id)
        ->and($audit->old_values)->toBe(['status' => 'draft'])
        ->and($audit->new_values['status'])->toBe('released')
        ->and($audit->new_values['released_at'])->toBe($purchaseOrder->released_at->toISOString())
        ->and(VendorInvoice::query()->count())->toBe($invoiceCount);

    $this->actingAs($actor)->post(route('purchasing.vendor-purchase-orders.release', $purchaseOrder))->assertRedirect();
    expect(AuditLog::query()->where('action', 'vendor_purchase_order.released')->count())->toBe(1)
        ->and(VendorInvoice::query()->count())->toBe($invoiceCount);
});

it('requires release permission Purchasing scope and owner, with explicit Super Admin permission', function () {
    $owner = vendorPurchaseOrderActor([...vendorPurchaseOrderPermissions(), 'vendor_purchase_orders.release']);
    $supplier = vendorPurchaseOrderSupplier('Scoped Release Supplier');
    $this->actingAs($owner)->post(route('purchasing.vendor-purchase-orders.store'), vendorPurchaseOrderPayload($supplier))->assertRedirect();
    $purchaseOrder = VendorPurchaseOrder::query()->firstOrFail();

    $withoutPermission = vendorPurchaseOrderActor(vendorPurchaseOrderPermissions());
    $this->actingAs($withoutPermission)->post(route('purchasing.vendor-purchase-orders.release', $purchaseOrder))->assertForbidden();
    $otherOwner = vendorPurchaseOrderActor([...vendorPurchaseOrderPermissions(), 'vendor_purchase_orders.release']);
    $this->actingAs($otherOwner)->post(route('purchasing.vendor-purchase-orders.release', $purchaseOrder))->assertForbidden();
    $wrongDepartment = vendorPurchaseOrderActor([...vendorPurchaseOrderPermissions(), 'vendor_purchase_orders.release'], 'OPS');
    $this->actingAs($wrongDepartment)->post(route('purchasing.vendor-purchase-orders.release', $purchaseOrder))->assertForbidden();

    $adminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();
    $releasePermission = Permission::query()->where('slug', 'vendor_purchase_orders.release')->firstOrFail();
    expect($adminRole->permissions()->where('permissions.id', $releasePermission->id)->exists())->toBeTrue();
    $adminRole->permissions()->detach($releasePermission->id);
    $admin = vendorPurchaseOrderActor([], 'OPS', true);
    $this->actingAs($admin)->post(route('purchasing.vendor-purchase-orders.release', $purchaseOrder))->assertForbidden();

    $adminRole->permissions()->attach($releasePermission->id);
    $authorizedAdmin = vendorPurchaseOrderActor([], 'OPS', true);
    $this->actingAs($authorizedAdmin)->post(route('purchasing.vendor-purchase-orders.release', $purchaseOrder))->assertRedirect();
    expect($purchaseOrder->fresh()->status)->toBe('released');
});

it('rejects statuses outside the draft and released database lifecycle', function () {
    $actor = vendorPurchaseOrderActor(vendorPurchaseOrderPermissions());
    $supplier = vendorPurchaseOrderSupplier('Invalid Status Supplier');
    app(VendorPurchaseOrderService::class)->createDraft(vendorPurchaseOrderPayload($supplier), $actor);
    $purchaseOrder = VendorPurchaseOrder::query()->firstOrFail();

    expect(fn () => DB::transaction(fn () => $purchaseOrder->newQuery()->whereKey($purchaseOrder->id)->update(['status' => 'approved'])))
        ->toThrow(QueryException::class);
});
