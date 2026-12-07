<?php

namespace App\Http\Controllers;

use App\Http\Requests\PurchaseRequests\StorePurchaseRequestRequest;
use App\Models\PurchaseRequest;
use App\Models\User;
use App\Services\BusinessDraftDataLifecycle;
use App\Services\CustomerPurchaseOrderReferenceAuthorization;
use App\Services\PaymentRequestAuthorization;
use App\Services\PurchaseRequestAuthorization;
use App\Services\PurchaseRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PurchaseRequestController extends Controller
{
    public function index(Request $request, PurchaseRequestAuthorization $authorization, BusinessDraftDataLifecycle $lifecycle): Response
    {
        Gate::authorize('viewAny', PurchaseRequest::class);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $validated = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'view' => ['nullable', 'in:active,deleted']]);
        $view = $validated['view'] ?? 'active';
        abort_if($view === 'deleted' && ! $lifecycle->enabled(), 404);
        $search = trim((string) ($validated['search'] ?? ''));
        $query = $authorization->visibleQuery($actor);
        $query = $view === 'deleted' ? $query->onlyTrashed() : $query;
        $purchaseRequests = $query
            ->where('status', 'draft')
            ->with(['requester:id,name', 'department:id,name,code', 'items'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('request_uuid', 'ilike', "%{$search}%")
                        ->orWhere('description', 'ilike', "%{$search}%")
                        ->orWhere('department_name_snapshot', 'ilike', "%{$search}%")
                        ->orWhereHas('items', fn ($items) => $items->where('description', 'ilike', "%{$search}%"));
                });
            })
            ->latest('id')->paginate(15)->withQueryString()
            ->through(fn (PurchaseRequest $purchaseRequest) => $this->summary($purchaseRequest) + [
                'canDelete' => $view === 'active' && $lifecycle->canDelete($actor, $purchaseRequest),
                'canRestore' => $view === 'deleted' && $lifecycle->canRestore($actor, $purchaseRequest),
            ]);

        return Inertia::render('accounting/purchase-requests/index', [
            'purchaseRequests' => $purchaseRequests,
            'canCreate' => $actor->can('create', PurchaseRequest::class),
            'canReview' => $actor->can('reviewAny', PurchaseRequest::class),
            'canManageDeleted' => $lifecycle->enabled(),
            'filters' => ['search' => $search, 'view' => $view],
        ]);
    }

    public function reviewIndex(Request $request, PurchaseRequestAuthorization $authorization): Response
    {
        Gate::authorize('reviewAny', PurchaseRequest::class);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $validated = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $search = trim((string) ($validated['search'] ?? ''));
        $purchaseRequests = $authorization->reviewQuery($actor)
            ->with(['requester:id,name', 'department:id,name,code'])
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('request_uuid', 'ilike', "%{$search}%")
                    ->orWhere('description', 'ilike', "%{$search}%");
            }))
            ->orderByDesc('submitted_at')->paginate(15)->withQueryString()
            ->through(fn (PurchaseRequest $purchaseRequest) => $this->summary($purchaseRequest) + [
                'requester' => $purchaseRequest->requester_name_snapshot,
                'department' => $purchaseRequest->department_name_snapshot,
                'submitted_at' => $purchaseRequest->submitted_at,
            ]);

        return Inertia::render('accounting/purchase-requests/review-index', [
            'purchaseRequests' => $purchaseRequests,
            'filters' => ['search' => $search],
        ]);
    }

    public function reviewShow(Request $request, int $purchaseRequest, PurchaseRequestAuthorization $authorization): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $record = $authorization->reviewQuery($actor)
            ->with(['requester:id,name', 'department:id,name,code', 'items'])
            ->whereKey($purchaseRequest)->firstOrFail();
        Gate::authorize('review', $record);

        return Inertia::render('accounting/purchase-requests/show', [
            'purchaseRequest' => $this->reviewDetail($record),
            'reviewMode' => true,
            'canApprove' => $actor->can('approve', $record),
            'canReject' => $actor->can('reject', $record),
        ]);
    }

    public function submit(Request $request, PurchaseRequest $purchaseRequest, PurchaseRequestService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $service->submit($purchaseRequest, $actor, $request);

        return to_route('accounting.purchase-requests.show', $purchaseRequest)
            ->with('status', 'Purchase Request berhasil diajukan untuk ditinjau.');
    }

    public function approve(Request $request, PurchaseRequest $purchaseRequest, PurchaseRequestService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $service->approve($purchaseRequest, $actor, $request);

        return to_route('accounting.purchase-requests.review.index')
            ->with('status', 'Purchase Request berhasil disetujui.');
    }

    public function reject(Request $request, PurchaseRequest $purchaseRequest, PurchaseRequestService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $validated = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:2000']]);
        $service->reject($purchaseRequest, $validated['reason'], $actor, $request);

        return to_route('accounting.purchase-requests.review.index')
            ->with('status', 'Purchase Request berhasil ditolak.');
    }

    public function create(Request $request, CustomerPurchaseOrderReferenceAuthorization $referenceAuthorization, PurchaseRequestAuthorization $authorization): Response
    {
        Gate::authorize('create', PurchaseRequest::class);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $customerPurchaseOrders = $referenceAuthorization->eligibleQuery($actor, 'purchase_request')->get()
            ->map(fn ($purchaseOrder) => [
                'id' => $purchaseOrder->id,
                'external_po_number' => $purchaseOrder->external_po_number,
                'po_date' => $purchaseOrder->getRawOriginal('po_date'),
                'customer_name' => $referenceAuthorization->customerName($purchaseOrder),
            ])->values();

        return Inertia::render('accounting/purchase-requests/create', [
            'customerPurchaseOrders' => $customerPurchaseOrders,
            'departmentAssignmentRequired' => $authorization->requiresExplicitDepartment($actor),
            'departments' => $authorization->selectableDepartments($actor)->map(fn ($department) => [
                'id' => $department->id,
                'name' => $department->name,
                'code' => $department->code,
            ])->values(),
        ]);
    }

    public function show(PurchaseRequest $purchaseRequest, Request $request, CustomerPurchaseOrderReferenceAuthorization $referenceAuthorization, PaymentRequestAuthorization $paymentRequestAuthorization): Response
    {
        Gate::authorize('view', $purchaseRequest);
        $purchaseRequest->load(['requester:id,name', 'department:id,name,code', 'items']);
        $actor = $request->user();
        $canViewReferences = $actor instanceof User && $referenceAuthorization->canReferenceForPurchaseRequest($actor);
        if ($canViewReferences) {
            $purchaseRequest->load('customerPurchaseOrders:id,external_po_number,po_date,customer_snapshot');
        }
        $paymentRequests = $actor instanceof User
            ? $paymentRequestAuthorization->visibleQuery($actor)->where('status', 'draft')
                ->whereHas('purchaseRequests', fn ($query) => $query->whereKey($purchaseRequest->getKey()))
                ->orderBy('payment_requests.id')->get(['payment_requests.id', 'request_uuid', 'payment_purpose', 'amount', 'currency', 'status'])
            : collect();

        return Inertia::render('accounting/purchase-requests/show', [
            'purchaseRequest' => $this->summary($purchaseRequest) + [
                'requester_id' => $purchaseRequest->requester_id,
                'department_id' => $purchaseRequest->department_id,
                'description' => $purchaseRequest->description,
                'requester_name_snapshot' => $purchaseRequest->requester_name_snapshot,
                'department_name_snapshot' => $purchaseRequest->department_name_snapshot,
                'department_code_snapshot' => $purchaseRequest->department_code_snapshot,
                'items' => $purchaseRequest->items->map(fn ($item) => [
                    'id' => $item->id,
                    'description' => $item->description,
                    'quantity' => $item->quantity,
                    'unit' => $item->unit,
                    'estimated_unit_price' => $item->estimated_unit_price,
                    'estimated_total' => $item->estimated_total,
                ])->values(),
                'created_at' => $purchaseRequest->created_at,
                'customer_purchase_orders' => $canViewReferences ? $purchaseRequest->customerPurchaseOrders->map(fn ($purchaseOrder) => [
                    'id' => $purchaseOrder->id,
                    'external_po_number' => $purchaseOrder->external_po_number,
                    'po_date' => $purchaseOrder->getRawOriginal('po_date'),
                    'customer_name' => $referenceAuthorization->customerName($purchaseOrder),
                ])->values() : [],
                'payment_requests' => $paymentRequests->map(fn ($paymentRequest) => [
                    'id' => $paymentRequest->id,
                    'request_uuid' => $paymentRequest->request_uuid,
                    'payment_purpose' => $paymentRequest->payment_purpose,
                    'amount' => $paymentRequest->amount,
                    'currency' => $paymentRequest->currency,
                    'status' => $paymentRequest->status,
                    'url' => route('accounting.payment-requests.show', $paymentRequest),
                ])->values(),
            ],
        ]);
    }

    public function store(StorePurchaseRequestRequest $request, PurchaseRequestService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $purchaseRequest = $service->createDraft($request->validated(), $actor, $request);

        return to_route('accounting.purchase-requests.show', $purchaseRequest)
            ->with('status', 'Draft Purchase Request berhasil disimpan.');
    }

    /** @return array<string, mixed> */
    private function summary(PurchaseRequest $purchaseRequest): array
    {
        return [
            'id' => $purchaseRequest->id,
            'request_uuid' => $purchaseRequest->request_uuid,
            'requester' => $purchaseRequest->requester_name_snapshot,
            'department' => $purchaseRequest->department_name_snapshot,
            'department_code' => $purchaseRequest->department_code_snapshot,
            'description' => $purchaseRequest->description,
            'item_count' => $purchaseRequest->items->count(),
            'total_estimated' => $purchaseRequest->total_estimated,
            'status' => $purchaseRequest->status,
            'created_at' => $purchaseRequest->created_at,
        ];
    }

    /** @return array<string, mixed> */
    private function reviewDetail(PurchaseRequest $purchaseRequest): array
    {
        return $this->summary($purchaseRequest) + [
            'requester_id' => $purchaseRequest->requester_id,
            'department_id' => $purchaseRequest->department_id,
            'requester_name_snapshot' => $purchaseRequest->requester_name_snapshot,
            'department_name_snapshot' => $purchaseRequest->department_name_snapshot,
            'department_code_snapshot' => $purchaseRequest->department_code_snapshot,
            'submitted_at' => $purchaseRequest->submitted_at,
            'submitted_by' => $purchaseRequest->submitter?->name,
            'approved_at' => $purchaseRequest->approved_at,
            'approved_by' => $purchaseRequest->approver?->name,
            'rejected_at' => $purchaseRequest->rejected_at,
            'rejected_by' => $purchaseRequest->rejector?->name,
            'rejection_reason' => $purchaseRequest->rejection_reason,
            'customer_purchase_orders' => [],
            'items' => $purchaseRequest->items->map(fn ($item) => [
                'id' => $item->id,
                'description' => $item->description,
                'quantity' => $item->quantity,
                'unit' => $item->unit,
                'estimated_unit_price' => $item->estimated_unit_price,
                'estimated_total' => $item->estimated_total,
            ])->values(),
        ];
    }
}
