<?php

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Models\VendorGoodsReceipt;
use App\Models\VendorGoodsReceiptItem;
use App\Models\VendorPurchaseOrder;
use App\Models\VendorPurchaseOrderItem;
use App\Services\VendorGoodsReceiptService;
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
    return ['vendor_purchase_orders.view', 'goods_receipts.view', 'goods_receipts.create'];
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

it('creates a temporary receipt draft with snapshots and metadata-only audit', function () {
    $actor = vendorGoodsReceiptActor(vendorGoodsReceiptPermissions());
    $purchaseOrder = vendorGoodsReceiptPurchaseOrder($actor);
    $poTotal = $purchaseOrder->total_amount;
    $this->actingAs($actor)->post(route('purchasing.goods-receipts.store'), vendorGoodsReceiptPayload($purchaseOrder, [
        'items' => [['vendor_purchase_order_item_id' => $purchaseOrder->items->first()->id, 'quantity' => '100.125']],
    ]))->assertRedirect();

    $receipt = VendorGoodsReceipt::query()->with('items')->firstOrFail();
    $audit = AuditLog::query()->where('action', 'goods_receipt.draft_created')->firstOrFail();
    expect($receipt->status)->toBe('draft')
        ->and($receipt->purchase_order_uuid_snapshot)->toBe($purchaseOrder->purchase_order_uuid)
        ->and($receipt->supplier_name_snapshot)->toBe('Supplier Penerimaan')
        ->and($receipt->items->first()->description_snapshot)->toBe('Kertas A4')
        ->and($receipt->items->first()->unit_snapshot)->toBe('rim')
        ->and($receipt->items->first()->quantity)->toBe('100.125')
        ->and($audit->new_values)->toHaveKeys(['receipt_uuid', 'vendor_purchase_order_id', 'purchase_order_uuid', 'item_count', 'status'])
        ->and($audit->new_values)->not->toHaveKey('items')
        ->and($audit->new_values)->not->toHaveKey('notes')
        ->and($purchaseOrder->fresh()->status)->toBe('draft')
        ->and($purchaseOrder->fresh()->total_amount)->toBe($poTotal)
        ->and($purchaseOrder->items()->firstOrFail()->quantity)->toBe('2.000');
});

it('lists searches paginates and scopes detail to receipt creator', function () {
    $owner = vendorGoodsReceiptActor(vendorGoodsReceiptPermissions());
    $other = vendorGoodsReceiptActor(vendorGoodsReceiptPermissions());
    for ($index = 0; $index < 12; $index++) {
        $purchaseOrder = vendorGoodsReceiptPurchaseOrder($owner, 'Mitra '.$index);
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

it('rejects PO or PO item references outside the accessible selected PO', function () {
    $actor = vendorGoodsReceiptActor(vendorGoodsReceiptPermissions());
    $otherOwner = vendorGoodsReceiptActor(vendorGoodsReceiptPermissions());
    $purchaseOrder = vendorGoodsReceiptPurchaseOrder($actor);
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
    $purchaseOrder = vendorGoodsReceiptPurchaseOrder($actor);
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
    $purchaseOrder = vendorGoodsReceiptPurchaseOrder($actor);
    $this->actingAs($actor)->post(route('purchasing.goods-receipts.store'), vendorGoodsReceiptPayload($purchaseOrder))->assertRedirect();
    $this->actingAs($actor)->post(route('purchasing.goods-receipts.store'), vendorGoodsReceiptPayload($purchaseOrder, [
        'recorded_date' => '2026-11-11',
    ]))->assertRedirect();
    expect(VendorGoodsReceipt::query()->where('vendor_purchase_order_id', $purchaseOrder->id)->count())->toBe(2);
});

it('uses a database composite foreign key to prevent cross-PO item references', function () {
    $actor = vendorGoodsReceiptActor(vendorGoodsReceiptPermissions());
    $purchaseOrder = vendorGoodsReceiptPurchaseOrder($actor, 'Supplier Pertama', 'Item Pertama');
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
    $purchaseOrder = vendorGoodsReceiptPurchaseOrder($actor);
    $this->actingAs($actor)->post(route('purchasing.goods-receipts.store'), vendorGoodsReceiptPayload($purchaseOrder))->assertRedirect();
    $receipt = VendorGoodsReceipt::query()->firstOrFail();
    $item = $receipt->items()->firstOrFail();
    expect(fn () => DB::transaction(fn () => $receipt->newQuery()->whereKey($receipt->id)->update(['status' => 'verified'])))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => $item->newQuery()->whereKey($item->id)->update(['quantity' => 0])))->toThrow(QueryException::class);
});
