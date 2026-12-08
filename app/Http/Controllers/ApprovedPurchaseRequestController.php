<?php

namespace App\Http\Controllers;

use App\Models\PurchaseRequest;
use App\Models\User;
use App\Services\CustomerPurchaseOrderReferenceAuthorization;
use App\Services\PurchaseRequestAuthorization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ApprovedPurchaseRequestController extends Controller
{
    public function index(Request $request, PurchaseRequestAuthorization $authorization): Response
    {
        $actor = $request->user();
        if (! $actor instanceof User) {
            abort(401);
        }

        Gate::authorize('viewApprovedAny', PurchaseRequest::class);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'department' => ['nullable', 'string', 'max:150'],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $department = trim((string) ($filters['department'] ?? ''));

        $query = $authorization->approvedVisibleQuery($actor)
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('request_uuid', 'ilike', "%{$search}%")
                ->orWhere('requester_name_snapshot', 'ilike', "%{$search}%")
                ->orWhere('department_name_snapshot', 'ilike', "%{$search}%")
                ->orWhere('description', 'ilike', "%{$search}%")
                ->orWhereHas('items', fn ($items) => $items->where('description', 'ilike', "%{$search}%"))))
            ->when($department !== '', fn ($query) => $query->where('department_name_snapshot', $department));

        $approvedPurchaseRequests = (clone $query)
            ->withCount('items')
            ->select([
                'id',
                'request_uuid',
                'requester_name_snapshot',
                'department_name_snapshot',
                'department_code_snapshot',
                'description',
                'total_estimated',
                'submitted_at',
                'approved_at',
                'status',
            ])
            ->orderByDesc('approved_at')
            ->paginate(10)->withQueryString();

        $departments = $authorization->approvedVisibleQuery($actor)
            ->select('department_name_snapshot')->distinct()->orderBy('department_name_snapshot')
            ->pluck('department_name_snapshot')->values();

        return Inertia::render('purchasing/approved-purchase-requests/index', [
            'purchaseRequests' => $approvedPurchaseRequests,
            'filters' => ['search' => $search, 'department' => $department],
            'departments' => $departments,
        ]);
    }

    public function show(
        Request $request,
        int $purchaseRequest,
        PurchaseRequestAuthorization $authorization,
        CustomerPurchaseOrderReferenceAuthorization $referenceAuthorization,
    ): Response {
        $actor = $request->user();
        if (! $actor instanceof User) {
            abort(401);
        }

        Gate::authorize('viewApprovedAny', PurchaseRequest::class);
        $record = $authorization->approvedVisibleQuery($actor)
            ->with(['items', 'approver:id,name'])
            ->whereKey($purchaseRequest)->firstOrFail();

        $customerPurchaseOrders = collect();
        if ($referenceAuthorization->canReferenceForPurchaseRequest($actor)) {
            $record->load('customerPurchaseOrders:id,external_po_number,po_date,customer_snapshot');
            $customerPurchaseOrders = $record->customerPurchaseOrders->map(fn ($purchaseOrder) => [
                'external_po_number' => $purchaseOrder->external_po_number,
                'po_date' => $purchaseOrder->getRawOriginal('po_date'),
                'customer_name' => $referenceAuthorization->customerName($purchaseOrder),
            ])->values();
        }

        return Inertia::render('purchasing/approved-purchase-requests/show', [
            'purchaseRequest' => [
                'id' => $record->id,
                'request_uuid' => $record->request_uuid,
                'requester_name' => $record->requester_name_snapshot,
                'department_name' => $record->department_name_snapshot,
                'department_code' => $record->department_code_snapshot,
                'description' => $record->description,
                'total_estimated' => $record->total_estimated,
                'status' => $record->status,
                'submitted_at' => $record->submitted_at,
                'approved_at' => $record->approved_at,
                'approved_by' => $record->approver?->name,
                'items' => $record->items->map(fn ($item) => [
                    'id' => $item->id,
                    'description' => $item->description,
                    'quantity' => $item->quantity,
                    'unit' => $item->unit,
                    'estimated_unit_price' => $item->estimated_unit_price,
                    'estimated_total' => $item->estimated_total,
                ])->values(),
                'customer_purchase_orders' => $customerPurchaseOrders,
            ],
        ]);
    }
}
