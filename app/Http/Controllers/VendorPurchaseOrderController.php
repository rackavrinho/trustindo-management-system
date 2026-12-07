<?php

namespace App\Http\Controllers;

use App\Http\Requests\VendorPurchaseOrders\StoreVendorPurchaseOrderRequest;
use App\Models\User;
use App\Models\VendorPurchaseOrder;
use App\Models\VendorQuotation;
use App\Services\BusinessDraftDataLifecycle;
use App\Services\CustomerPurchaseOrderReferenceAuthorization;
use App\Services\VendorPurchaseOrderAuthorization;
use App\Services\VendorPurchaseOrderService;
use App\Services\VendorQuotationAuthorization;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class VendorPurchaseOrderController extends Controller
{
    public function index(Request $request, VendorPurchaseOrderAuthorization $authorization, BusinessDraftDataLifecycle $lifecycle): Response
    {
        $actor = $request->user();
        if (! $actor instanceof User) {
            abort(401);
        }
        Gate::authorize('viewAny', VendorPurchaseOrder::class);

        $validated = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'view' => ['nullable', 'in:active,deleted']]);
        $view = $validated['view'] ?? 'active';
        abort_if($view === 'deleted' && ! $lifecycle->enabled(), 404);
        $search = trim((string) ($validated['search'] ?? ''));
        $query = $authorization->visibleQuery($actor);
        $query = $view === 'deleted' ? $query->onlyTrashed() : $query;
        if ($search !== '') {
            $query->where(function ($query) use ($search): void {
                $query->whereLike('purchase_order_uuid', "%{$search}%")
                    ->orWhereLike('supplier_name_snapshot', "%{$search}%")
                    ->orWhereLike('vendor_quotation_reference_snapshot', "%{$search}%");
            });
        }

        return Inertia::render('purchasing/vendor-purchase-orders/index', [
            'purchaseOrders' => $query->select([
                'id', 'purchase_order_uuid', 'supplier_id', 'vendor_quotation_id', 'supplier_name_snapshot', 'vendor_quotation_reference_snapshot',
                'department_id', 'department_code_snapshot', 'created_by', 'draft_date', 'currency', 'total_amount', 'status', 'released_at', 'created_at', 'deleted_at',
            ])->orderByDesc('draft_date')->orderByDesc('id')->paginate(10)->withQueryString()
                ->through(function (VendorPurchaseOrder $purchaseOrder) use ($actor, $view, $lifecycle): array {
                    $canDelete = $view === 'active' && $lifecycle->canDelete($actor, $purchaseOrder);
                    $canRestore = $view === 'deleted' && $lifecycle->canRestore($actor, $purchaseOrder);
                    $data = $purchaseOrder->toArray();
                    unset($data['created_by'], $data['supplier_id'], $data['vendor_quotation_id'], $data['department_code_snapshot'], $data['released_at'], $data['deleted_at']);

                    return $data + ['canDelete' => $canDelete, 'canRestore' => $canRestore];
                }),
            'filters' => ['search' => $search, 'view' => $view],
            'canCreate' => $actor->can('create', VendorPurchaseOrder::class),
            'canManageDeleted' => $lifecycle->enabled(),
        ]);
    }

    public function create(
        Request $request,
        VendorQuotationAuthorization $quotationAuthorization,
        CustomerPurchaseOrderReferenceAuthorization $customerPoAuthorization,
        VendorPurchaseOrderAuthorization $authorization,
    ): Response {
        Gate::authorize('create', VendorPurchaseOrder::class);
        $actor = $request->user();
        if (! $actor instanceof User) {
            abort(401);
        }

        $suppliers = $authorization->selectableSuppliersForCreate($actor)->orderBy('name')->get(['id', 'name']);
        $vendorQuotations = $actor->can('viewAny', VendorQuotation::class)
            ? $quotationAuthorization->visibleQuery($actor)
                ->select(['id', 'supplier_id', 'supplier_name_snapshot', 'vendor_reference_number', 'quotation_date', 'currency'])
                ->orderByDesc('quotation_date')
                ->get()
            : collect();
        $customerPurchaseOrders = $customerPoAuthorization->eligibleQuery($actor, 'vendor_purchase_order')->get()
            ->map(fn ($purchaseOrder) => [
                'id' => $purchaseOrder->id,
                'external_po_number' => $purchaseOrder->external_po_number,
                'po_date' => $purchaseOrder->getRawOriginal('po_date'),
                'customer_name' => $customerPoAuthorization->customerName($purchaseOrder),
            ])->values();

        return Inertia::render('purchasing/vendor-purchase-orders/create', [
            'suppliers' => $suppliers,
            'vendorQuotations' => $vendorQuotations,
            'hasSuppliers' => $suppliers->isNotEmpty(),
            'customerPurchaseOrders' => $customerPurchaseOrders,
            'departmentAssignmentRequired' => $authorization->requiresExplicitDepartment($actor),
            'departments' => $authorization->selectableDepartments($actor)->map(fn ($department) => [
                'id' => $department->id,
                'name' => $department->name,
                'code' => $department->code,
            ])->values(),
        ]);
    }

    public function store(StoreVendorPurchaseOrderRequest $request, VendorPurchaseOrderService $service): RedirectResponse
    {
        $actor = $request->user();
        if (! $actor instanceof User) {
            abort(401);
        }
        $purchaseOrder = $service->createDraft($request->validated(), $actor, $request);

        return to_route('purchasing.vendor-purchase-orders.show', $purchaseOrder)
            ->with('status', 'Draft Purchase Order berhasil dibuat. Draft ini belum diterbitkan.');
    }

    public function show(VendorPurchaseOrder $vendorPurchaseOrder, Request $request, CustomerPurchaseOrderReferenceAuthorization $customerPoAuthorization): Response
    {
        Gate::authorize('view', $vendorPurchaseOrder);
        $vendorPurchaseOrder->load(['items', 'releaser:id,name']);
        $actor = $request->user();
        $canViewReferences = $actor instanceof User && $customerPoAuthorization->canReferenceForVendorPurchaseOrder($actor);
        if ($canViewReferences) {
            $vendorPurchaseOrder->load('customerPurchaseOrders:id,external_po_number,po_date,customer_snapshot');
        }

        return Inertia::render('purchasing/vendor-purchase-orders/show', [
            'purchaseOrder' => [
                'id' => $vendorPurchaseOrder->id,
                'purchase_order_uuid' => $vendorPurchaseOrder->purchase_order_uuid,
                'supplier_name' => $vendorPurchaseOrder->supplier_name_snapshot,
                'vendor_quotation_reference' => $vendorPurchaseOrder->vendor_quotation_reference_snapshot,
                'draft_date' => $vendorPurchaseOrder->getRawOriginal('draft_date'),
                'currency' => $vendorPurchaseOrder->currency,
                'notes' => $vendorPurchaseOrder->notes,
                'total_amount' => $vendorPurchaseOrder->total_amount,
                'creator' => $vendorPurchaseOrder->creator_name_snapshot,
                'department' => $vendorPurchaseOrder->department_name_snapshot,
                'status' => $vendorPurchaseOrder->status,
                'released_at' => $vendorPurchaseOrder->getRawOriginal('released_at') === null
                    ? null
                    : CarbonImmutable::parse((string) $vendorPurchaseOrder->getRawOriginal('released_at'))->toISOString(),
                'released_by' => $vendorPurchaseOrder->releaser?->name,
                'created_at' => $vendorPurchaseOrder->created_at,
                'items' => $vendorPurchaseOrder->items->map(fn ($item) => [
                    'id' => $item->id,
                    'description' => $item->description,
                    'quantity' => $item->quantity,
                    'unit' => $item->unit,
                    'unit_price' => $item->unit_price,
                    'line_total' => $item->line_total,
                ])->values(),
                'customer_purchase_orders' => $canViewReferences ? $vendorPurchaseOrder->customerPurchaseOrders->map(fn ($purchaseOrder) => [
                    'id' => $purchaseOrder->id,
                    'external_po_number' => $purchaseOrder->external_po_number,
                    'po_date' => $purchaseOrder->getRawOriginal('po_date'),
                    'customer_name' => $customerPoAuthorization->customerName($purchaseOrder),
                ])->values() : [],
            ],
            'canRelease' => $request->user()?->can('release', $vendorPurchaseOrder) ?? false,
            'statusMessage' => $request->session()->get('status'),
        ]);
    }

    public function release(Request $request, VendorPurchaseOrder $vendorPurchaseOrder, VendorPurchaseOrderService $service): RedirectResponse
    {
        Gate::authorize('release', $vendorPurchaseOrder);
        $actor = $request->user();
        if (! $actor instanceof User) {
            abort(401);
        }

        $released = $service->release($vendorPurchaseOrder, $actor, $request);

        return to_route('purchasing.vendor-purchase-orders.show', $vendorPurchaseOrder)
            ->with('status', $released ? 'Vendor Purchase Order berhasil di-release.' : 'Vendor Purchase Order sudah berstatus released.');
    }
}
