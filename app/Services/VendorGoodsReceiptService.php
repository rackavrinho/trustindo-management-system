<?php

namespace App\Services;

use App\Models\Department;
use App\Models\User;
use App\Models\VendorGoodsReceipt;
use App\Models\VendorGoodsReceiptItem;
use App\Models\VendorPurchaseOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class VendorGoodsReceiptService
{
    public function __construct(
        private readonly PurchasingDepartmentResolver $departmentResolver,
        private readonly AuditLogService $auditLogService,
    ) {}

    /** @param array<string, mixed> $data */
    public function createDraft(array $data, User $actor, ?Request $request = null): VendorGoodsReceipt
    {
        $departmentId = isset($data['department_id']) && $data['department_id'] !== '' ? (int) $data['department_id'] : null;
        $department = $this->departmentResolver->resolve(
            $actor,
            $departmentId,
            'goods_receipts.create',
            'goods_receipts.assign_department',
        );
        $purchaseOrder = VendorPurchaseOrder::query()
            ->whereKey((int) $data['vendor_purchase_order_id'])
            ->firstOrFail();
        Gate::forUser($actor)->authorize('createForPurchaseOrder', [VendorGoodsReceipt::class, $purchaseOrder, $department]);
        abort_unless($purchaseOrder->status === 'released', 422, 'Goods Receipt hanya dapat merujuk Vendor Purchase Order yang sudah released.');
        abort_unless((int) $purchaseOrder->department_id === (int) $department->getKey(), 422, 'Department Goods Receipt harus sama dengan Department Vendor PO.');
        $items = $data['items'];
        abort_unless(is_array($items) && $items !== [], 422);

        return DB::transaction(function () use ($data, $actor, $request, $purchaseOrder, $departmentId, $items): VendorGoodsReceipt {
            $purchaseOrder = VendorPurchaseOrder::query()
                ->lockForUpdate()
                ->whereKey($purchaseOrder->getKey())
                ->firstOrFail();
            $department = $this->departmentResolver->resolve(
                $actor,
                $departmentId,
                'goods_receipts.create',
                'goods_receipts.assign_department',
            );
            $department = Department::query()->lockForUpdate()
                ->whereKey($department->getKey())
                ->where('code', 'PURCHASING')
                ->where('is_active', true)
                ->firstOrFail();
            abort_unless($purchaseOrder->status === 'released', 422, 'Goods Receipt hanya dapat merujuk Vendor Purchase Order yang sudah released.');
            Gate::forUser($actor)->authorize('createForPurchaseOrder', [VendorGoodsReceipt::class, $purchaseOrder, $department]);
            abort_unless((int) $purchaseOrder->department_id === (int) $department->getKey(), 422, 'Department Goods Receipt harus sama dengan Department Vendor PO.');

            $itemIds = array_map(
                fn (array $item): int => (int) $item['vendor_purchase_order_item_id'],
                array_values($items),
            );
            if (count(array_unique($itemIds)) !== count($itemIds)) {
                throw ValidationException::withMessages(['items' => 'Item PO yang sama tidak dapat dicatat dua kali dalam satu draft.']);
            }

            $purchaseOrderItems = $purchaseOrder->items()
                ->whereIn('id', $itemIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            if ($purchaseOrderItems->count() !== count($itemIds)) {
                throw ValidationException::withMessages(['items' => 'Pilih item yang berasal dari Purchase Order yang dipilih.']);
            }

            $receipt = VendorGoodsReceipt::query()->create([
                'receipt_uuid' => (string) Str::uuid(),
                'vendor_purchase_order_id' => $purchaseOrder->getKey(),
                'purchase_order_uuid_snapshot' => $purchaseOrder->purchase_order_uuid,
                'supplier_name_snapshot' => $purchaseOrder->supplier_name_snapshot,
                'recorded_date' => $data['recorded_date'],
                'source_reference' => isset($data['source_reference']) && trim((string) $data['source_reference']) !== ''
                    ? trim((string) $data['source_reference'])
                    : null,
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== ''
                    ? trim((string) $data['notes'])
                    : null,
                'created_by' => $actor->getKey(),
                'department_id' => $department->getKey(),
                'creator_name_snapshot' => $actor->name,
                'department_name_snapshot' => $department->name,
                'department_code_snapshot' => $department->code,
                'status' => 'draft',
            ]);

            foreach (array_values($items) as $item) {
                $purchaseOrderItem = $purchaseOrderItems->get((int) $item['vendor_purchase_order_item_id']);
                if ($purchaseOrderItem === null) {
                    throw ValidationException::withMessages(['items' => 'Item PO tidak tersedia untuk dicatat.']);
                }

                $withinOrderedQuantity = DB::selectOne(
                    'select case when coalesce(sum(quantity), 0) + cast(? as numeric) <= cast(? as numeric) then 1 else 0 end as within_ordered_quantity from vendor_goods_receipt_items where vendor_purchase_order_id = ? and vendor_purchase_order_item_id = ?',
                    [(string) $item['quantity'], (string) $purchaseOrderItem->quantity, $purchaseOrder->getKey(), $purchaseOrderItem->getKey()],
                );
                if ((int) ($withinOrderedQuantity->within_ordered_quantity ?? 0) !== 1) {
                    throw ValidationException::withMessages([
                        'items' => "Total kuantitas Goods Receipt untuk item {$purchaseOrderItem->description} melebihi kuantitas PO yang tersisa.",
                    ]);
                }

                VendorGoodsReceiptItem::query()->create([
                    'vendor_goods_receipt_id' => $receipt->getKey(),
                    'vendor_purchase_order_id' => $purchaseOrder->getKey(),
                    'vendor_purchase_order_item_id' => $purchaseOrderItem->getKey(),
                    'description_snapshot' => $purchaseOrderItem->description,
                    'unit_snapshot' => $purchaseOrderItem->unit,
                    'quantity' => (string) $item['quantity'],
                ]);
            }

            $this->auditLogService->recordVendorGoodsReceiptDraftCreated($receipt, $actor, count($items), $request);

            return $receipt->refresh()->load(['items.purchaseOrderItem', 'purchaseOrder']);
        });
    }
}
