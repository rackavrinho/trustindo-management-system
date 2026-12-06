<?php

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Models\VendorGoodsReceipt;
use App\Models\VendorGoodsReceiptItem;
use App\Models\VendorInvoice;
use App\Models\VendorPurchaseOrder;
use App\Models\VendorPurchaseOrderItem;
use App\Services\VendorGoodsReceiptService;
use App\Services\VendorPurchaseOrderService;
use Database\Seeders\RbacSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RbacSeeder::class);
});

function vendorGoodsReceiptActor(array $permissions, string $department = 'PURCHASING', bool $superAdmin = false): User
{
    $dept = Department::query()->firstOrCreate(['code' => $department], ['name' => $department, 'is_active' => true]);
    $position = $dept->positions()->create(['name' => 'Receipt draft user', 'code' => 'VGR-'.Str::random(8), 'is_active' => true]);
    $user = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'position_id' => $position->id]);
    $role = $superAdmin
        ? Role::query()->where('slug', 'super_admin')->firstOrFail()
        : Role::query()->create(['name' => 'Receipt role '.Str::random(5), 'slug' => 'vgr_'.Str::lower(Str::random(12))]);
    $role->permissions()->syncWithoutDetaching(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
    $user->roles()->attach($role->id);

    return $user;
}

function vendorGoodsReceiptPermissions(): array
{
    return ['vendor_purchase_orders.view', 'vendor_purchase_orders.release', 'goods_receipts.view', 'goods_receipts.create'];
}

function vendorGoodsReceiptPurchaseOrder(User $creator, string $supplierName = 'Supplier Penerimaan', string $itemDescription = 'Kertas A4'): VendorPurchaseOrder
{
    $department = $creator->position()->firstOrFail()->department()->firstOrFail();
    $supplierCreator = User::factory()->create(['is_active' => true]);
    $supplier = Supplier::query()->create(['name' => $supplierName, 'created_by' => $supplierCreator->id]);
    $purchaseOrder = VendorPurchaseOrder::query()->create([
        'purchase_order_uuid' => (string) Str::uuid(),
        'supplier_id' => $supplier->id,
        'supplier_name_snapshot' => $supplier->name,
        'draft_date' => '2026-11-10',
        'currency' => 'IDR',
        'total_amount' => '20000.00',
        'created_by' => $creator->id,
        'department_id' => $department->id,
        'creator_name_snapshot' => $creator->name,
        'department_name_snapshot' => $department->name,
        'department_code_snapshot' => $department->code,
        'status' => 'draft',
    ]);
    VendorPurchaseOrderItem::query()->create([
        'vendor_purchase_order_id' => $purchaseOrder->id,
        'description' => $itemDescription,
        'quantity' => '2.000',
        'unit' => 'rim',
        'unit_price' => '10000.00',
        'line_total' => '20000.00',
        'sort_order' => 0,
    ]);

    return $purchaseOrder->load('items');
}

function vendorGoodsReceiptReleasedPurchaseOrder(User $creator, string $supplierName = 'Supplier Penerimaan', string $itemDescription = 'Kertas A4'): VendorPurchaseOrder
{
    $purchaseOrder = vendorGoodsReceiptPurchaseOrder($creator, $supplierName, $itemDescription);
    app(VendorPurchaseOrderService::class)->release($purchaseOrder, $creator);

    return $purchaseOrder->fresh()->load('items');
}

function vendorGoodsReceiptPayload(VendorPurchaseOrder $purchaseOrder, array $overrides = []): array
{
    return array_replace([
        'vendor_purchase_order_id' => $purchaseOrder->id,
        'recorded_date' => '2026-11-10',
        'source_reference' => 'SRC-001',
        'notes' => 'Catatan sementara',
        'items' => [[
            'vendor_purchase_order_item_id' => $purchaseOrder->items->first()->id,
            'quantity' => '1.250',
        ]],
    ], $overrides);
}

function unassignedVendorGoodsReceiptActor(array $permissions, bool $configured = false, array $modules = ['purchasing']): User
{
    $role = Role::query()->create(['name' => 'Unassigned receipt role '.Str::random(6), 'slug' => 'unassigned_gr_'.Str::lower(Str::random(12))]);
    $permissionIds = collect($permissions)->map(fn (string $slug) => Permission::query()->firstOrCreate(
        ['slug' => $slug],
        ['name' => $slug, 'module' => str_starts_with($slug, 'vendor_purchase_orders.') ? 'vendor_purchase_orders' : 'goods_receipts'],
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

it('links a Purchasing invoice draft to an accessible released PO and its matching draft receipt', function () {
    $actor = vendorGoodsReceiptActor([
        ...vendorGoodsReceiptPermissions(), 'purchasing.vendor_invoices.view', 'purchasing.vendor_invoices.create', 'suppliers.view',
    ]);
    $purchaseOrder = vendorGoodsReceiptReleasedPurchaseOrder($actor, 'Vendor Invoice Link');
    $this->actingAs($actor)->post(route('purchasing.goods-receipts.store'), vendorGoodsReceiptPayload($purchaseOrder))->assertRedirect();
    $receipt = VendorGoodsReceipt::query()->firstOrFail();
    $payload = [
        'vendor_name' => 'Vendor Invoice Link', 'vendor_invoice_number' => 'INV-GR-PO-1',
        'supplier_id' => $purchaseOrder->supplier_id, 'invoice_date' => '2026-11-24', 'amount' => '100.00', 'currency' => 'IDR',
        'vendor_purchase_order_ids' => [$purchaseOrder->id], 'goods_receipt_ids' => [$receipt->id],
    ];
    $this->actingAs($actor)->post(route('purchasing.vendor-invoices.store'), $payload)->assertRedirect();
    $invoice = VendorInvoice::query()->firstOrFail();
    expect($invoice->status)->toBe('draft')
        ->and($invoice->amount)->toBe('100.00')
        ->and($invoice->vendorPurchaseOrders()->whereKey($purchaseOrder->id)->exists())->toBeTrue()
        ->and($invoice->goodsReceipts()->whereKey($receipt->id)->exists())->toBeTrue()
        ->and($receipt->fresh()->status)->toBe('draft')
        ->and($purchaseOrder->fresh()->status)->toBe('released');
});

it('rejects an accessible PO reference paired with a receipt from another PO', function () {
    $actor = vendorGoodsReceiptActor([
        ...vendorGoodsReceiptPermissions(), 'purchasing.vendor_invoices.view', 'purchasing.vendor_invoices.create', 'suppliers.view',
    ]);
    $purchaseOrder = vendorGoodsReceiptReleasedPurchaseOrder($actor, 'Vendor One');
    $otherOrder = vendorGoodsReceiptReleasedPurchaseOrder($actor, 'Vendor Two');
    $this->actingAs($actor)->post(route('purchasing.goods-receipts.store'), vendorGoodsReceiptPayload($otherOrder))->assertRedirect();
    $receipt = VendorGoodsReceipt::query()->firstOrFail();
    $this->actingAs($actor)->post(route('purchasing.vendor-invoices.store'), [
        'vendor_name' => 'Vendor One', 'vendor_invoice_number' => 'INV-MISMATCH', 'invoice_date' => '2026-11-24',
        'supplier_id' => $purchaseOrder->supplier_id,
        'amount' => '100.00', 'currency' => 'IDR', 'vendor_purchase_order_ids' => [$purchaseOrder->id],
        'goods_receipt_ids' => [$receipt->id],
    ])->assertSessionHasErrors('goods_receipt_ids');
    expect(VendorInvoice::query()->count())->toBe(0);
});

it('rejects unavailable Vendor PO IDs and vendor snapshot mismatches', function () {
    $actor = vendorGoodsReceiptActor([
        ...vendorGoodsReceiptPermissions(), 'purchasing.vendor_invoices.view', 'purchasing.vendor_invoices.create', 'suppliers.view',
    ]);
    $purchaseOrder = vendorGoodsReceiptReleasedPurchaseOrder($actor, 'Supplier Exact');
    $payload = [
        'vendor_name' => 'Supplier Exact', 'supplier_id' => $purchaseOrder->supplier_id, 'vendor_invoice_number' => 'INV-INVALID-PO', 'invoice_date' => '2026-11-24',
        'amount' => '100.00', 'currency' => 'IDR', 'vendor_purchase_order_ids' => [999999],
    ];
    $this->actingAs($actor)->post(route('purchasing.vendor-invoices.store'), $payload)->assertSessionHasErrors('vendor_purchase_order_ids');
    $payload['vendor_invoice_number'] = 'INV-WRONG-VENDOR';
    $payload['vendor_purchase_order_ids'] = [$purchaseOrder->id];
    $duplicateNameSupplier = Supplier::query()->create(['name' => 'Supplier Exact', 'created_by' => $actor->id]);
    $payload['supplier_id'] = $duplicateNameSupplier->id;
    $this->actingAs($actor)->post(route('purchasing.vendor-invoices.store'), $payload)->assertSessionHasErrors('vendor_purchase_order_ids');
    expect(VendorInvoice::query()->count())->toBe(0);
});

it('creates a temporary receipt draft with snapshots and metadata-only audit', function () {
    $actor = vendorGoodsReceiptActor(vendorGoodsReceiptPermissions());
    $purchaseOrder = vendorGoodsReceiptReleasedPurchaseOrder($actor);
    $poTotal = $purchaseOrder->total_amount;
    $this->actingAs($actor)->post(route('purchasing.goods-receipts.store'), vendorGoodsReceiptPayload($purchaseOrder, [
        'items' => [['vendor_purchase_order_item_id' => $purchaseOrder->items->first()->id, 'quantity' => '1.250']],
    ]))->assertRedirect();

    $receipt = VendorGoodsReceipt::query()->with('items')->firstOrFail();
    $audit = AuditLog::query()->where('action', 'goods_receipt.draft_created')->firstOrFail();
    expect($receipt->status)->toBe('draft')
        ->and($receipt->purchase_order_uuid_snapshot)->toBe($purchaseOrder->purchase_order_uuid)
        ->and($receipt->supplier_name_snapshot)->toBe('Supplier Penerimaan')
        ->and($receipt->items->first()->description_snapshot)->toBe('Kertas A4')
        ->and($receipt->items->first()->unit_snapshot)->toBe('rim')
        ->and($receipt->items->first()->quantity)->toBe('1.250')
        ->and($audit->new_values)->toHaveKeys(['receipt_uuid', 'vendor_purchase_order_id', 'purchase_order_uuid', 'department_id', 'item_count', 'status'])
        ->and($audit->new_values)->not->toHaveKey('items')
        ->and($audit->new_values)->not->toHaveKey('notes')
        ->and($purchaseOrder->fresh()->status)->toBe('released')
        ->and($purchaseOrder->fresh()->total_amount)->toBe($poTotal)
        ->and($purchaseOrder->items()->firstOrFail()->quantity)->toBe('2.000');
});

it('lists searches paginates and scopes detail to receipt creator', function () {
    $owner = vendorGoodsReceiptActor(vendorGoodsReceiptPermissions());
    $other = vendorGoodsReceiptActor(vendorGoodsReceiptPermissions());
    for ($index = 0; $index < 12; $index++) {
        $purchaseOrder = vendorGoodsReceiptReleasedPurchaseOrder($owner, 'Mitra '.$index);
        app(VendorGoodsReceiptService::class)->createDraft(vendorGoodsReceiptPayload($purchaseOrder), $owner);
    }
    $this->actingAs($owner)->get(route('purchasing.goods-receipts.index', ['search' => 'Mitra 1']))
        ->assertOk()->assertInertia(fn ($page) => $page->component('purchasing/goods-receipts/index')->where('receipts.total', 3));
    $this->actingAs($owner)->get(route('purchasing.goods-receipts.index', ['page' => 2]))
        ->assertOk()->assertInertia(fn ($page) => $page->where('receipts.current_page', 2)->where('receipts.last_page', 2));
    $receipt = VendorGoodsReceipt::query()->where('created_by', $owner->id)->firstOrFail();
    $this->actingAs($owner)->get(route('purchasing.goods-receipts.show', $receipt))->assertOk()
        ->assertInertia(fn ($page) => $page->where('receipt.status', 'draft')->has('receipt.items', 1));
    $this->actingAs($other)->get(route('purchasing.goods-receipts.show', $receipt))->assertForbidden();
    $this->actingAs($other)->get(route('purchasing.goods-receipts.index'))->assertInertia(fn ($page) => $page->where('receipts.total', 0));
});

it('requires explicit permissions active user and active Purchasing scope', function () {
    $wrongDepartment = vendorGoodsReceiptActor(vendorGoodsReceiptPermissions(), 'OPS');
    $this->actingAs($wrongDepartment)->get(route('purchasing.goods-receipts.index'))->assertForbidden();
    $noPermission = vendorGoodsReceiptActor(['vendor_purchase_orders.view']);
    $this->actingAs($noPermission)->get(route('purchasing.goods-receipts.index'))->assertForbidden();
    $inactiveUser = vendorGoodsReceiptActor(vendorGoodsReceiptPermissions());
    $inactiveUser->forceFill(['is_active' => false])->save();
    $this->actingAs($inactiveUser)->get(route('purchasing.goods-receipts.index'))->assertRedirect(route('login'));
    $inactiveDepartment = vendorGoodsReceiptActor(vendorGoodsReceiptPermissions());
    $inactiveDepartment->position->department->forceFill(['is_active' => false])->save();
    $this->actingAs($inactiveDepartment)->get(route('purchasing.goods-receipts.index'))->assertForbidden();
});

it('assigns Super Admin receipt and PO view permissions while preserving explicit backend checks', function () {
    $adminRole = Role::query()->where('slug', 'super_admin')->firstOrFail();
    $permissions = Permission::query()->whereIn('slug', ['goods_receipts.view', 'vendor_purchase_orders.view'])->pluck('id');
    expect($adminRole->permissions()->whereIn('permissions.id', $permissions)->count())->toBe(2);
    $adminWithoutPermission = vendorGoodsReceiptActor([], 'OPS', true);
    $adminRole->permissions()->detach($permissions);
    $this->actingAs($adminWithoutPermission)->get(route('purchasing.goods-receipts.index'))->assertForbidden();

    $adminRole->permissions()->attach($permissions);
    $admin = vendorGoodsReceiptActor([], 'OPS', true);
    $this->actingAs($admin)->get(route('purchasing.goods-receipts.index'))->assertOk();
});

it('requires explicit create and Department assignment permissions for a user without a Department', function () {
    $actor = unassignedVendorGoodsReceiptActor(['goods_receipts.view', 'goods_receipts.create', 'vendor_purchase_orders.view']);
    expect($actor->can('create', VendorGoodsReceipt::class))->toBeFalse();
    $this->actingAs($actor)->get(route('purchasing.goods-receipts.create'))->assertForbidden();

    $assignmentOnly = unassignedVendorGoodsReceiptActor(['goods_receipts.view', 'goods_receipts.assign_department', 'vendor_purchase_orders.view']);
    expect($assignmentOnly->can('create', VendorGoodsReceipt::class))->toBeFalse();
    $this->actingAs($assignmentOnly)->get(route('purchasing.goods-receipts.create'))->assertForbidden();
});

it('creates Goods Receipt for an unassigned user only after explicit Department selection and matching PO scope', function () {
    $actor = unassignedVendorGoodsReceiptActor([
        'suppliers.view', 'vendor_purchase_orders.view', 'vendor_purchase_orders.create', 'vendor_purchase_orders.assign_department',
        'goods_receipts.view', 'goods_receipts.create', 'goods_receipts.assign_department',
    ]);
    Department::query()->firstOrCreate(['code' => 'PURCHASING'], ['name' => 'Purchasing', 'is_active' => true]);
    $department = Department::query()->where('code', 'PURCHASING')->firstOrFail();
    $supplierCreator = User::factory()->create(['is_active' => true]);
    $supplier = Supplier::query()->create(['name' => 'Explicit Receipt Supplier', 'created_by' => $supplierCreator->id]);
    $purchaseOrder = app(VendorPurchaseOrderService::class)->createDraft([
        'supplier_id' => $supplier->id,
        'department_id' => $department->id,
        'draft_date' => '2026-11-10',
        'currency' => 'IDR',
        'items' => [[
            'description' => 'Kertas A4',
            'quantity' => '2.000',
            'unit' => 'rim',
            'unit_price' => '10000.00',
        ]],
    ], $actor);
    $releaser = vendorGoodsReceiptActor(['vendor_purchase_orders.release'], 'PURCHASING', true);
    app(VendorPurchaseOrderService::class)->release($purchaseOrder, $releaser);
    $purchaseOrder = $purchaseOrder->fresh()->load('items');

    $this->actingAs($actor)->get(route('purchasing.goods-receipts.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('departmentAssignmentRequired', true)->where('hasPurchaseOrders', false)->has('departments', 1));
    $this->actingAs($actor)->get(route('purchasing.goods-receipts.create', ['department_id' => $department->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('selectedDepartmentId', $department->id)->where('hasPurchaseOrders', true)->has('purchaseOrders', 1));

    $this->actingAs($actor)->post(route('purchasing.goods-receipts.store'), vendorGoodsReceiptPayload($purchaseOrder, [
        'department_id' => $department->id,
        'items' => [['vendor_purchase_order_item_id' => $purchaseOrder->items->first()->id, 'quantity' => '1.250']],
    ]))->assertRedirect();

    $receipt = VendorGoodsReceipt::query()->with('items')->firstOrFail();
    $audit = AuditLog::query()->where('action', 'goods_receipt.draft_created')->firstOrFail();
    expect($receipt->status)->toBe('draft')
        ->and($receipt->department_id)->toBe($department->id)
        ->and($receipt->department_name_snapshot)->toBe($department->name)
        ->and($receipt->created_by)->toBe($actor->id)
        ->and($receipt->items->first()->quantity)->toBe('1.250')
        ->and($audit->actor_id)->toBe($actor->id)
        ->and($audit->new_values['department_id'])->toBe($department->id)
        ->and($purchaseOrder->fresh()->status)->toBe('released');
    $this->actingAs($actor)->get(route('purchasing.goods-receipts.show', $receipt))->assertOk();
    $this->actingAs($actor)->get(route('purchasing.goods-receipts.index'))
        ->assertOk()->assertInertia(fn ($page) => $page->where('receipts.total', 1));
});

it('rejects non-Purchasing or inactive Department submissions for Goods Receipt', function () {
    $poCreator = vendorGoodsReceiptActor([...vendorGoodsReceiptPermissions(), 'vendor_purchase_orders.create']);
    $purchaseOrder = vendorGoodsReceiptReleasedPurchaseOrder($poCreator);
    $actor = unassignedVendorGoodsReceiptActor([
        'goods_receipts.view', 'goods_receipts.create', 'goods_receipts.assign_department', 'vendor_purchase_orders.view',
    ]);
    $other = Department::query()->create(['code' => 'OPS', 'name' => 'Operational', 'is_active' => true]);
    $inactive = Department::query()->create(['code' => 'INACTIVE', 'name' => 'Inactive', 'is_active' => false]);

    foreach ([$other->id, $inactive->id, 999999] as $departmentId) {
        $this->actingAs($actor)->from(route('purchasing.goods-receipts.create'))
            ->post(route('purchasing.goods-receipts.store'), vendorGoodsReceiptPayload($purchaseOrder, ['department_id' => $departmentId]))
            ->assertSessionHasErrors('department_id');
    }
    expect(VendorGoodsReceipt::query()->count())->toBe(0);
});

it('rejects a released PO whose Department does not match the explicitly selected Goods Receipt Department', function () {
    $poCreator = vendorGoodsReceiptActor(vendorGoodsReceiptPermissions());
    $purchaseOrder = vendorGoodsReceiptReleasedPurchaseOrder($poCreator);
    $other = Department::query()->create(['code' => 'OPS', 'name' => 'Operational', 'is_active' => true]);
    $purchaseOrder->forceFill(['department_id' => $other->id])->save();
    $actor = unassignedVendorGoodsReceiptActor([
        'goods_receipts.view', 'goods_receipts.create', 'goods_receipts.assign_department', 'vendor_purchase_orders.view',
    ]);
    $purchasing = Department::query()->where('code', 'PURCHASING')->firstOrFail();

    $this->actingAs($actor)->post(route('purchasing.goods-receipts.store'), vendorGoodsReceiptPayload($purchaseOrder, [
        'department_id' => $purchasing->id,
    ]))->assertForbidden();
    expect(VendorGoodsReceipt::query()->count())->toBe(0);
});

it('keeps explicit Goods Receipt Department assignment subject to module access', function () {
    $actor = unassignedVendorGoodsReceiptActor([
        'goods_receipts.view', 'goods_receipts.create', 'goods_receipts.assign_department', 'vendor_purchase_orders.view',
    ], true, ['accounting']);

    expect($actor->hasPermission('goods_receipts.create'))->toBeFalse()
        ->and($actor->hasPermission('goods_receipts.assign_department'))->toBeFalse();
    $this->actingAs($actor)->get(route('purchasing.goods-receipts.create'))->assertForbidden();
});

it('registers receipt Department assignment without automatic grants', function () {
    expect(Permission::query()->where('slug', 'goods_receipts.assign_department')->value('module'))->toBe('goods_receipts')
        ->and(config('module_access.permission_modules')['goods_receipts.assign_department'])->toBe('purchasing');
    $role = Role::query()->where('slug', 'super_admin')->firstOrFail();
    expect($role->permissions()->where('slug', 'goods_receipts.assign_department')->exists())->toBeFalse();
});

it('rejects PO or PO item references outside the accessible selected PO', function () {
    $actor = vendorGoodsReceiptActor(vendorGoodsReceiptPermissions());
    $otherOwner = vendorGoodsReceiptActor(vendorGoodsReceiptPermissions());
    $purchaseOrder = vendorGoodsReceiptReleasedPurchaseOrder($actor);
    $foreignPurchaseOrder = vendorGoodsReceiptPurchaseOrder($otherOwner, 'Other Supplier', 'Other item');

    $this->actingAs($actor)->post(route('purchasing.goods-receipts.store'), vendorGoodsReceiptPayload($foreignPurchaseOrder))
        ->assertForbidden();
    $this->actingAs($actor)->post(route('purchasing.goods-receipts.store'), vendorGoodsReceiptPayload($purchaseOrder, [
        'items' => [['vendor_purchase_order_item_id' => $foreignPurchaseOrder->items->first()->id, 'quantity' => '1.000']],
    ]))->assertSessionHasErrors('items');
    $this->actingAs($actor)->post(route('purchasing.goods-receipts.store'), vendorGoodsReceiptPayload($purchaseOrder, [
        'items' => [['vendor_purchase_order_item_id' => 999999, 'quantity' => '1.000']],
    ]))->assertSessionHasErrors('items.0.vendor_purchase_order_item_id');
    expect(VendorGoodsReceipt::query()->count())->toBe(0);
});

it('validates date positive quantity precision item count and duplicate item IDs', function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    $actor = vendorGoodsReceiptActor(vendorGoodsReceiptPermissions());
    $purchaseOrder = vendorGoodsReceiptReleasedPurchaseOrder($actor);
    $itemId = $purchaseOrder->items->first()->id;
    foreach ([
        ['recorded_date' => '10-11-2026'],
        ['items' => []],
        ['items' => [['vendor_purchase_order_item_id' => $itemId, 'quantity' => '0']]],
        ['items' => [['vendor_purchase_order_item_id' => $itemId, 'quantity' => '-1.000']]],
        ['items' => [['vendor_purchase_order_item_id' => $itemId, 'quantity' => '1.0001']]],
        ['items' => [
            ['vendor_purchase_order_item_id' => $itemId, 'quantity' => '1.000'],
            ['vendor_purchase_order_item_id' => $itemId, 'quantity' => '2.000'],
        ]],
    ] as $invalid) {
        $this->actingAs($actor)->from(route('purchasing.goods-receipts.create'))
            ->post(route('purchasing.goods-receipts.store'), vendorGoodsReceiptPayload($purchaseOrder, $invalid))
            ->assertSessionHasErrors();
    }
    expect(VendorGoodsReceipt::query()->count())->toBe(0);
});

it('allows multiple independent receipt drafts for one PO', function () {
    $actor = vendorGoodsReceiptActor(vendorGoodsReceiptPermissions());
    $purchaseOrder = vendorGoodsReceiptReleasedPurchaseOrder($actor);
    $this->actingAs($actor)->post(route('purchasing.goods-receipts.store'), vendorGoodsReceiptPayload($purchaseOrder))->assertRedirect();
    $this->actingAs($actor)->post(route('purchasing.goods-receipts.store'), vendorGoodsReceiptPayload($purchaseOrder, [
        'recorded_date' => '2026-11-11',
        'items' => [['vendor_purchase_order_item_id' => $purchaseOrder->items->first()->id, 'quantity' => '0.750']],
    ]))->assertRedirect();
    expect(VendorGoodsReceipt::query()->where('vendor_purchase_order_id', $purchaseOrder->id)->count())->toBe(2);
});

it('allows partial receipts cumulatively but rejects duplicate quantity beyond the ordered amount', function () {
    $actor = vendorGoodsReceiptActor(vendorGoodsReceiptPermissions());
    $purchaseOrder = vendorGoodsReceiptReleasedPurchaseOrder($actor);
    $item = $purchaseOrder->items->first();

    $this->actingAs($actor)->post(route('purchasing.goods-receipts.store'), vendorGoodsReceiptPayload($purchaseOrder, [
        'items' => [['vendor_purchase_order_item_id' => $item->id, 'quantity' => '1.250']],
    ]))->assertRedirect();
    $this->actingAs($actor)->post(route('purchasing.goods-receipts.store'), vendorGoodsReceiptPayload($purchaseOrder, [
        'recorded_date' => '2026-11-11',
        'items' => [['vendor_purchase_order_item_id' => $item->id, 'quantity' => '0.750']],
    ]))->assertRedirect();
    $this->actingAs($actor)->from(route('purchasing.goods-receipts.create'))
        ->post(route('purchasing.goods-receipts.store'), vendorGoodsReceiptPayload($purchaseOrder, [
            'recorded_date' => '2026-11-12',
            'items' => [['vendor_purchase_order_item_id' => $item->id, 'quantity' => '0.001']],
        ]))->assertSessionHasErrors('items');

    expect(VendorGoodsReceipt::query()->where('vendor_purchase_order_id', $purchaseOrder->id)->count())->toBe(2)
        ->and(VendorGoodsReceiptItem::query()->where('vendor_purchase_order_item_id', $item->id)->sum('quantity'))->toBe('2.000');
});

it('keeps historical draft PO receipts readable and does not make draft POs selectable for new receipts', function () {
    $actor = vendorGoodsReceiptActor(vendorGoodsReceiptPermissions());
    $draftPurchaseOrder = vendorGoodsReceiptPurchaseOrder($actor);
    $this->actingAs($actor)->get(route('purchasing.goods-receipts.create'))
        ->assertInertia(fn ($page) => $page->has('purchaseOrders', 0));
    $receipt = VendorGoodsReceipt::query()->create([
        'receipt_uuid' => (string) Str::uuid(),
        'vendor_purchase_order_id' => $draftPurchaseOrder->id,
        'purchase_order_uuid_snapshot' => $draftPurchaseOrder->purchase_order_uuid,
        'supplier_name_snapshot' => $draftPurchaseOrder->supplier_name_snapshot,
        'recorded_date' => '2026-11-10',
        'created_by' => $actor->id,
        'department_id' => $actor->position->department_id,
        'creator_name_snapshot' => $actor->name,
        'department_name_snapshot' => 'Purchasing',
        'department_code_snapshot' => 'PURCHASING',
        'status' => 'draft',
    ]);
    VendorGoodsReceiptItem::query()->create([
        'vendor_goods_receipt_id' => $receipt->id,
        'vendor_purchase_order_id' => $draftPurchaseOrder->id,
        'vendor_purchase_order_item_id' => $draftPurchaseOrder->items->first()->id,
        'description_snapshot' => $draftPurchaseOrder->items->first()->description,
        'unit_snapshot' => $draftPurchaseOrder->items->first()->unit,
        'quantity' => '0.500',
    ]);

    $this->actingAs($actor)->get(route('purchasing.goods-receipts.show', $receipt))
        ->assertOk()->assertInertia(fn ($page) => $page->where('receipt.purchase_order_status', 'draft')->has('receipt.items', 1));
    expect($draftPurchaseOrder->fresh()->status)->toBe('draft')
        ->and($receipt->fresh()->status)->toBe('draft');
});

it('uses a database composite foreign key to prevent cross-PO item references', function () {
    $actor = vendorGoodsReceiptActor(vendorGoodsReceiptPermissions());
    $purchaseOrder = vendorGoodsReceiptReleasedPurchaseOrder($actor, 'Supplier Pertama', 'Item Pertama');
    $otherPurchaseOrder = vendorGoodsReceiptPurchaseOrder($actor, 'Supplier Kedua', 'Item Kedua');
    $this->actingAs($actor)->post(route('purchasing.goods-receipts.store'), vendorGoodsReceiptPayload($purchaseOrder))->assertRedirect();
    $receipt = VendorGoodsReceipt::query()->firstOrFail();

    expect(fn () => DB::transaction(fn () => VendorGoodsReceiptItem::query()->create([
        'vendor_goods_receipt_id' => $receipt->id,
        'vendor_purchase_order_id' => $purchaseOrder->id,
        'vendor_purchase_order_item_id' => $otherPurchaseOrder->items->first()->id,
        'description_snapshot' => 'Item Kedua',
        'unit_snapshot' => 'rim',
        'quantity' => '1.000',
    ])))->toThrow(QueryException::class);
});

it('enforces receipt status and positive quantity constraints in PostgreSQL', function () {
    $actor = vendorGoodsReceiptActor(vendorGoodsReceiptPermissions());
    $purchaseOrder = vendorGoodsReceiptReleasedPurchaseOrder($actor);
    $this->actingAs($actor)->post(route('purchasing.goods-receipts.store'), vendorGoodsReceiptPayload($purchaseOrder))->assertRedirect();
    $receipt = VendorGoodsReceipt::query()->firstOrFail();
    $item = $receipt->items()->firstOrFail();
    expect(fn () => DB::transaction(fn () => $receipt->newQuery()->whereKey($receipt->id)->update(['status' => 'verified'])))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => $item->newQuery()->whereKey($item->id)->update(['quantity' => 0])))->toThrow(QueryException::class);
});
