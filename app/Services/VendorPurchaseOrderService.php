<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Supplier;
use App\Models\User;
use App\Models\VendorPurchaseOrder;
use App\Models\VendorPurchaseOrderItem;
use App\Models\VendorQuotation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class VendorPurchaseOrderService
{
    public function __construct(
        private readonly CustomerPurchaseOrderReferenceAuthorization $customerPoAuthorization,
        private readonly PurchasingDepartmentResolver $departmentResolver,
        private readonly AuditLogService $auditLogService,
    ) {}

    /** @param array<string, mixed> $data */
    public function createDraft(array $data, User $actor, ?Request $request = null): VendorPurchaseOrder
    {
        $supplier = Supplier::query()->whereKey((int) $data['supplier_id'])->firstOrFail();
        Gate::forUser($actor)->authorize('createForSupplier', [VendorPurchaseOrder::class, $supplier]);

        $departmentId = isset($data['department_id']) && $data['department_id'] !== '' ? (int) $data['department_id'] : null;
        $items = $data['items'];
        abort_unless(is_array($items) && $items !== [], 422);

        return DB::transaction(function () use ($data, $actor, $request, $supplier, $departmentId, $items): VendorPurchaseOrder {
            $supplier = Supplier::query()->lockForUpdate()->whereKey($supplier->getKey())->firstOrFail();
            Gate::forUser($actor)->authorize('createForSupplier', [VendorPurchaseOrder::class, $supplier]);

            $department = $this->departmentResolver->resolve(
                $actor,
                $departmentId,
                'vendor_purchase_orders.create',
                'vendor_purchase_orders.assign_department',
            );
            $department = Department::query()->lockForUpdate()
                ->whereKey($department->getKey())
                ->where('code', 'PURCHASING')
                ->where('is_active', true)
                ->firstOrFail();

            $quotation = null;
            $quotationId = $data['vendor_quotation_id'] ?? null;
            if ($quotationId !== null && $quotationId !== '') {
                $quotation = VendorQuotation::query()->lockForUpdate()->findOrFail((int) $quotationId);
                Gate::forUser($actor)->authorize('view', $quotation);
                abort_unless($quotation->supplier_id === $supplier->getKey(), 422, 'Quotation Vendor harus berasal dari Supplier yang sama.');
            }

            $customerPoIds = array_values(array_unique(array_map('intval', $data['customer_purchase_order_ids'] ?? [])));
            $customerPos = $this->customerPoAuthorization->eligibleQuery($actor, 'vendor_purchase_order')
                ->whereIn('customer_purchase_orders.id', $customerPoIds)
                ->lockForUpdate()
                ->get();
            if ($customerPos->count() !== count($customerPoIds)) {
                throw ValidationException::withMessages(['customer_purchase_order_ids' => 'Satu atau lebih Customer PO tidak tersedia untuk direferensikan.']);
            }
            foreach ($customerPos as $customerPo) {
                Gate::forUser($actor)->authorize('referenceForVendorPurchaseOrder', $customerPo);
            }

            $computedItems = [];
            $lineTotals = [];
            foreach (array_values($items) as $index => $item) {
                if (! is_array($item)) {
                    continue;
                }

                $quantity = (string) $item['quantity'];
                $unitPrice = (string) $item['unit_price'];
                $line = DB::selectOne(
                    'select round(cast(? as numeric) * cast(? as numeric), 2) as amount',
                    [$quantity, $unitPrice],
                );
                $lineTotal = (string) ($line->amount ?? '0.00');
                $computedItems[] = [
                    'description' => trim((string) $item['description']),
                    'quantity' => $quantity,
                    'unit' => trim((string) $item['unit']),
                    'unit_price' => $unitPrice,
                    'line_total' => $lineTotal,
                    'sort_order' => $index,
                ];
                $lineTotals[] = $lineTotal;
            }

            $values = implode(', ', array_fill(0, count($lineTotals), '(cast(? as numeric))'));
            $total = DB::selectOne(
                "select coalesce(sum(amount), 0)::numeric(32, 2) as amount from (values {$values}) as purchase_order_lines(amount)",
                $lineTotals,
            );
            $totalAmount = (string) ($total->amount ?? '0.00');

            $purchaseOrder = VendorPurchaseOrder::query()->create([
                'purchase_order_uuid' => (string) Str::uuid(),
                'supplier_id' => $supplier->getKey(),
                'supplier_name_snapshot' => $supplier->name,
                'vendor_quotation_id' => $quotation?->getKey(),
                'vendor_quotation_reference_snapshot' => $quotation?->vendor_reference_number,
                'draft_date' => $data['draft_date'],
                'currency' => $data['currency'],
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
                'total_amount' => $totalAmount,
                'created_by' => $actor->getKey(),
                'department_id' => $department->getKey(),
                'creator_name_snapshot' => $actor->name,
                'department_name_snapshot' => $department->name,
                'department_code_snapshot' => $department->code,
                'status' => 'draft',
            ]);

            foreach ($computedItems as $item) {
                VendorPurchaseOrderItem::query()->create([
                    'vendor_purchase_order_id' => $purchaseOrder->getKey(),
                    ...$item,
                ]);
            }

            if ($customerPoIds !== []) {
                $purchaseOrder->customerPurchaseOrders()->attach($customerPoIds);
            }

            $this->auditLogService->recordVendorPurchaseOrderDraftCreated($purchaseOrder, $actor, count($items), $request);
            if ($customerPoIds !== []) {
                $this->auditLogService->recordCustomerPurchaseOrderReferencesLinked($purchaseOrder, 'vendor_purchase_order.customer_pos_linked', $customerPoIds, $actor, $request);
            }

            return $purchaseOrder->refresh()->load(['items', 'supplier', 'vendorQuotation']);
        });
    }

    /** Release a Purchasing draft exactly once; returns false on an authorized repeat. */
    public function release(VendorPurchaseOrder $purchaseOrder, User $actor, ?Request $request = null): bool
    {
        Gate::forUser($actor)->authorize('release', $purchaseOrder);

        return DB::transaction(function () use ($purchaseOrder, $actor, $request): bool {
            $lockedPurchaseOrder = VendorPurchaseOrder::query()
                ->whereKey($purchaseOrder->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            Gate::forUser($actor)->authorize('release', $lockedPurchaseOrder);

            if ($lockedPurchaseOrder->status === 'released') {
                return false;
            }

            if ($lockedPurchaseOrder->status !== 'draft') {
                throw ValidationException::withMessages([
                    'purchase_order' => 'Vendor Purchase Order hanya dapat di-release dari status draft.',
                ]);
            }

            $previousStatus = $lockedPurchaseOrder->status;
            $lockedPurchaseOrder->forceFill([
                'status' => 'released',
                'released_at' => now(),
                'released_by' => $actor->getKey(),
            ])->save();
            $lockedPurchaseOrder->refresh();

            $this->auditLogService->recordVendorPurchaseOrderReleased($lockedPurchaseOrder, $actor, $previousStatus, $request);

            return true;
        }, attempts: 3);
    }
}
