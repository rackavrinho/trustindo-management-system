<?php

namespace App\Http\Controllers;

use App\Http\Requests\VendorGoodsReceipts\StoreVendorGoodsReceiptRequest;
use App\Models\Department;
use App\Models\User;
use App\Models\VendorGoodsReceipt;
use App\Models\VendorGoodsReceiptItem;
use App\Models\VendorPurchaseOrder;
use App\Services\VendorGoodsReceiptAuthorization;
use App\Services\VendorGoodsReceiptService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class VendorGoodsReceiptController extends Controller
{
    public function index(Request $request, VendorGoodsReceiptAuthorization $authorization): Response
    {
        $actor = $request->user();
        if (! $actor instanceof User) {
            abort(401);
        }
        Gate::authorize('viewAny', VendorGoodsReceipt::class);

        $validated = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $search = trim((string) ($validated['search'] ?? ''));
        $query = $authorization->visibleQuery($actor);
        if ($search !== '') {
            $query->where(function ($query) use ($search): void {
                $query->whereLike('receipt_uuid', "%{$search}%")
                    ->orWhereLike('purchase_order_uuid_snapshot', "%{$search}%")
                    ->orWhereLike('supplier_name_snapshot', "%{$search}%");
            });
        }

        return Inertia::render('purchasing/goods-receipts/index', [
            'receipts' => $query->select([
                'id', 'receipt_uuid', 'vendor_purchase_order_id', 'purchase_order_uuid_snapshot',
                'supplier_name_snapshot', 'recorded_date', 'status', 'created_at',
            ])->orderByDesc('recorded_date')->orderByDesc('id')->paginate(10)->withQueryString(),
            'filters' => ['search' => $search],
            'canCreate' => $actor->can('create', VendorGoodsReceipt::class),
        ]);
    }

    public function create(Request $request, VendorGoodsReceiptAuthorization $authorization): Response
    {
        Gate::authorize('create', VendorGoodsReceipt::class);
        $actor = $request->user();
        if (! $actor instanceof User) {
            abort(401);
        }

        $requiresExplicitDepartment = $authorization->requiresExplicitDepartment($actor);
        $request->validate([
            'department_id' => $requiresExplicitDepartment
                ? ['nullable', 'integer', Rule::exists('departments', 'id')->where(fn ($query) => $query->where('code', 'PURCHASING')->where('is_active', true))]
                : ['prohibited'],
        ]);
        $selectedDepartmentId = $request->filled('department_id') ? (int) $request->input('department_id') : null;
        $department = $requiresExplicitDepartment
            ? ($selectedDepartmentId === null ? null : $authorization->resolveDepartment($actor, $selectedDepartmentId))
            : $authorization->resolveDepartment($actor, null);

        $purchaseOrders = $authorization->selectablePurchaseOrdersForCreate($actor, $department)
            ->with(['items:id,vendor_purchase_order_id,description,quantity,unit'])
            ->select(['id', 'department_id', 'purchase_order_uuid', 'supplier_name_snapshot', 'draft_date', 'status'])
            ->where('status', 'released')
            ->orderByDesc('draft_date')
            ->get();
        $remainingByItem = DB::table('vendor_purchase_order_items as purchase_order_item')
            ->leftJoin('vendor_goods_receipt_items as receipt_item', function ($join): void {
                $join->on('receipt_item.vendor_purchase_order_id', '=', 'purchase_order_item.vendor_purchase_order_id')
                    ->on('receipt_item.vendor_purchase_order_item_id', '=', 'purchase_order_item.id');
            })
            ->whereIn('purchase_order_item.vendor_purchase_order_id', $purchaseOrders->modelKeys())
            ->groupBy('purchase_order_item.id', 'purchase_order_item.quantity')
            ->selectRaw('purchase_order_item.id, coalesce(sum(receipt_item.quantity), 0)::numeric(12, 3)::text as recorded_quantity, greatest(purchase_order_item.quantity - coalesce(sum(receipt_item.quantity), 0), 0)::numeric(12, 3)::text as remaining_quantity')
            ->get()
            ->keyBy('id');

        $purchaseOrders = $purchaseOrders
            ->map(fn (VendorPurchaseOrder $purchaseOrder) => [
                'id' => $purchaseOrder->id,
                'purchase_order_uuid' => $purchaseOrder->purchase_order_uuid,
                'supplier_name_snapshot' => $purchaseOrder->supplier_name_snapshot,
                'draft_date' => $purchaseOrder->getRawOriginal('draft_date'),
                'status' => $purchaseOrder->status,
                'items' => $purchaseOrder->items->map(fn ($item) => [
                    'id' => $item->id,
                    'description' => $item->description,
                    'quantity' => $item->quantity,
                    'unit' => $item->unit,
                    'recorded_quantity' => $remainingByItem->get($item->id)->recorded_quantity ?? '0.000',
                    'remaining_quantity' => $remainingByItem->get($item->id)->remaining_quantity ?? $item->quantity,
                ])->values(),
            ])->values();

        return Inertia::render('purchasing/goods-receipts/create', [
            'purchaseOrders' => $purchaseOrders,
            'hasPurchaseOrders' => $purchaseOrders->isNotEmpty(),
            'departmentAssignmentRequired' => $requiresExplicitDepartment,
            'selectedDepartmentId' => $selectedDepartmentId,
            'departments' => $authorization->selectableDepartments($actor)->map(fn (Department $department) => [
                'id' => $department->id,
                'name' => $department->name,
                'code' => $department->code,
            ])->values(),
        ]);
    }

    public function store(StoreVendorGoodsReceiptRequest $request, VendorGoodsReceiptService $service): RedirectResponse
    {
        $actor = $request->user();
        if (! $actor instanceof User) {
            abort(401);
        }
        $receipt = $service->createDraft($request->validated(), $actor, $request);

        return to_route('purchasing.goods-receipts.show', $receipt)
            ->with('status', 'Draft catatan penerimaan sementara berhasil disimpan. Data belum diverifikasi.');
    }

    public function show(VendorGoodsReceipt $goodsReceipt): Response
    {
        Gate::authorize('view', $goodsReceipt);
        $goodsReceipt->load(['items.purchaseOrderItem', 'purchaseOrder']);

        return Inertia::render('purchasing/goods-receipts/show', [
            'receipt' => [
                'id' => $goodsReceipt->id,
                'receipt_uuid' => $goodsReceipt->receipt_uuid,
                'purchase_order_uuid' => $goodsReceipt->purchase_order_uuid_snapshot,
                'purchase_order_status' => $goodsReceipt->purchaseOrder->status,
                'supplier_name' => $goodsReceipt->supplier_name_snapshot,
                'recorded_date' => $goodsReceipt->getRawOriginal('recorded_date'),
                'source_reference' => $goodsReceipt->source_reference,
                'notes' => $goodsReceipt->notes,
                'creator' => $goodsReceipt->creator_name_snapshot,
                'department' => $goodsReceipt->department_name_snapshot,
                'status' => $goodsReceipt->status,
                'created_at' => $goodsReceipt->created_at,
                'items' => $goodsReceipt->items->map(fn (VendorGoodsReceiptItem $item) => [
                    'id' => $item->id,
                    'description' => $item->description_snapshot,
                    'unit' => $item->unit_snapshot,
                    'ordered_quantity' => $item->purchaseOrderItem?->quantity,
                    'recorded_quantity' => $item->quantity,
                ])->values(),
            ],
        ]);
    }
}
