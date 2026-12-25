<?php

namespace App\Http\Controllers;

use App\Http\Requests\PaymentRequests\StorePaymentRequestRequest;
use App\Models\PaymentRequest;
use App\Models\User;
use App\Services\PaymentRequestAuthorization;
use App\Services\PaymentRequestService;
use App\Services\PurchaseRequestAuthorization;
use App\Services\VendorInvoiceAuthorization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PaymentRequestController extends Controller
{
    public function index(Request $request, PaymentRequestAuthorization $authorization): Response
    {
        Gate::authorize('viewAny', PaymentRequest::class);
        $validated = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $search = trim((string) ($validated['search'] ?? ''));
        $paymentRequests = $authorization->visibleQuery($request->user())
            ->where('status', 'draft')
            ->with(['requester:id,name', 'department:id,name,code'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('request_uuid', 'ilike', "%{$search}%")
                        ->orWhere('payment_purpose', 'ilike', "%{$search}%")
                        ->orWhere('recipient', 'ilike', "%{$search}%")
                        ->orWhere('department_name_snapshot', 'ilike', "%{$search}%");
                });
            })
            ->latest('id')->paginate(15)->withQueryString()
            ->through(fn (PaymentRequest $paymentRequest) => $this->summary($paymentRequest));

        return Inertia::render('accounting/payment-requests/index', [
            'paymentRequests' => $paymentRequests,
            'filters' => ['search' => $search],
            'canCreate' => $request->user()?->can('create', PaymentRequest::class) ?? false,
        ]);
    }

    public function create(Request $request, VendorInvoiceAuthorization $invoiceAuthorization, PurchaseRequestAuthorization $purchaseRequestAuthorization, PaymentRequestAuthorization $authorization): Response
    {
        Gate::authorize('create', PaymentRequest::class);

        $actor = $request->user();
        $invoices = $actor instanceof User ? $invoiceAuthorization->paymentRequestSelectableQuery($actor)->orderByDesc('id')->get(['id', 'invoice_uuid', 'vendor_name', 'supplier_id', 'vendor_invoice_number', 'amount', 'currency', 'status']) : collect();
        $purchaseRequests = $actor instanceof User
            ? $purchaseRequestAuthorization->visibleQuery($actor)->whereIn('status', ['draft', 'approved'])->with('department:id,name')->orderByDesc('id')->get(['id', 'request_uuid', 'department_id', 'department_name_snapshot', 'total_estimated', 'status', 'created_at'])
            : collect();

        return Inertia::render('accounting/payment-requests/create', [
            'today' => now('Asia/Jakarta')->toDateString(),
            'vendorInvoices' => $invoices,
            'purchaseRequests' => $purchaseRequests->map(fn ($purchaseRequest) => [
                'id' => $purchaseRequest->id,
                'request_uuid' => $purchaseRequest->request_uuid,
                'created_at' => $purchaseRequest->created_at?->toDateString(),
                'department' => $purchaseRequest->department_name_snapshot,
                'status' => $purchaseRequest->status,
                'total_estimated' => $purchaseRequest->total_estimated,
            ])->values(),
            'departmentAssignmentRequired' => $actor instanceof User && $authorization->requiresExplicitDepartment($actor),
            'departments' => $actor instanceof User ? $authorization->selectableDepartments($actor)->map(fn ($department) => [
                'id' => $department->id,
                'name' => $department->name,
                'code' => $department->code,
            ])->values() : collect(),
        ]);
    }

    public function show(Request $request, PaymentRequest $paymentRequest, VendorInvoiceAuthorization $invoiceAuthorization, PurchaseRequestAuthorization $purchaseRequestAuthorization): Response
    {
        Gate::authorize('view', $paymentRequest);
        $paymentRequest->load(['requester:id,name', 'department:id,name,code']);
        $actor = $request->user();
        $authorizedInvoices = $actor instanceof User
            ? $paymentRequest->vendorInvoices()->get()->filter(fn ($invoice) => $invoiceAuthorization->canReferenceForPaymentRequest($actor, $invoice))->values()
            : collect();
        $authorizedPurchaseRequests = $actor instanceof User
            ? $purchaseRequestAuthorization->visibleQuery($actor)
                ->whereHas('paymentRequests', fn ($query) => $query->whereKey($paymentRequest->getKey()))
                ->orderBy('purchase_requests.id')->get(['purchase_requests.id', 'request_uuid', 'department_name_snapshot', 'total_estimated', 'status'])
            : collect();

        return Inertia::render('accounting/payment-requests/show', [
            'paymentRequest' => $this->summary($paymentRequest) + [
                'requester_id' => $paymentRequest->requester_id,
                'department_id' => $paymentRequest->department_id,
                'requester_name_snapshot' => $paymentRequest->requester_name_snapshot,
                'department_name_snapshot' => $paymentRequest->department_name_snapshot,
                'department_code_snapshot' => $paymentRequest->department_code_snapshot,
                'payment_purpose' => $paymentRequest->payment_purpose,
                'recipient' => $paymentRequest->recipient,
                'requested_at' => $paymentRequest->getRawOriginal('requested_at'),
                'notes' => $paymentRequest->notes,
                'created_at' => $paymentRequest->created_at,
                'vendor_invoices' => $authorizedInvoices->map(function ($invoice) use ($actor, $invoiceAuthorization): array {
                    $data = $invoice->only(['id', 'invoice_uuid', 'vendor_name', 'vendor_invoice_number', 'amount', 'currency', 'status']);
                    if ($actor instanceof User && $invoiceAuthorization->canView($actor, $invoice)) {
                        $data['url'] = route('accounting.vendor-invoices.show', $invoice);
                    }

                    return $data;
                })->values(),
                'purchase_requests' => $authorizedPurchaseRequests->map(fn ($purchaseRequest) => [
                    'id' => $purchaseRequest->id,
                    'request_uuid' => $purchaseRequest->request_uuid,
                    'department' => $purchaseRequest->department_name_snapshot,
                    'total_estimated' => $purchaseRequest->total_estimated,
                    'status' => $purchaseRequest->status,
                    'url' => route('accounting.purchase-requests.show', $purchaseRequest),
                ])->values(),
            ],
        ]);
    }

    public function store(StorePaymentRequestRequest $request, PaymentRequestService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $paymentRequest = $service->createDraft($request->validated(), $actor, $request);

        return to_route('accounting.payment-requests.show', $paymentRequest)
            ->with('status', 'Draft Payment Request berhasil disimpan.');
    }

    /** @return array<string, mixed> */
    private function summary(PaymentRequest $paymentRequest): array
    {
        return [
            'id' => $paymentRequest->id,
            'request_uuid' => $paymentRequest->request_uuid,
            'requester' => $paymentRequest->requester_name_snapshot,
            'department' => $paymentRequest->department_name_snapshot,
            'department_code' => $paymentRequest->department_code_snapshot,
            'payment_purpose' => $paymentRequest->payment_purpose,
            'recipient' => $paymentRequest->recipient,
            'amount' => $paymentRequest->amount,
            'currency' => $paymentRequest->currency,
            'requested_at' => $paymentRequest->getRawOriginal('requested_at'),
            'status' => $paymentRequest->status,
            'created_at' => $paymentRequest->created_at,
        ];
    }
}
