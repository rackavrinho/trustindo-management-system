<?php

namespace App\Http\Controllers;

use App\Http\Requests\CustomerInvoices\StoreCustomerInvoiceRequest;
use App\Models\CustomerInvoice;
use App\Models\CustomerInvoicePurchaseOrder;
use App\Models\CustomerPurchaseOrder;
use App\Models\User;
use App\Services\CustomerInvoiceAuthorization;
use App\Services\CustomerInvoiceService;
use App\Services\OperationalReconciliationAuthorization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CustomerInvoiceController extends Controller
{
    public function index(Request $request, CustomerInvoiceAuthorization $authorization): Response
    {
        Gate::authorize('viewAny', CustomerInvoice::class);
        $validated = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $search = trim((string) ($validated['search'] ?? ''));
        $invoices = $authorization->visibleQuery($request->user())
            ->with(['customer:id,name', 'creator:id,name', 'purchaseOrders:id,external_po_number'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('invoice_uuid', 'ilike', "%{$search}%")
                        ->orWhereHas('customer', fn ($customers) => $customers->whereLike('name', "%{$search}%"))
                        ->orWhereHas('purchaseOrders', fn ($purchaseOrders) => $purchaseOrders->whereLike('external_po_number', "%{$search}%"));
                });
            })
            ->latest('id')->paginate(15)->withQueryString()
            ->through(fn (CustomerInvoice $invoice) => $this->summary($invoice));

        return Inertia::render('sales/customer-invoices/index', [
            'invoices' => $invoices,
            'canCreate' => $request->user()?->can('create', CustomerInvoice::class) ?? false,
            'filters' => ['search' => $search],
            'status' => ['draft' => 'Draft'],
        ]);
    }

    public function create(Request $request, CustomerInvoiceAuthorization $authorization, OperationalReconciliationAuthorization $reconciliationAuthorization): Response
    {
        Gate::authorize('create', CustomerInvoice::class);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        return Inertia::render('sales/customer-invoices/create', [
            'purchaseOrders' => $authorization->accessiblePurchaseOrdersQuery($actor)
                ->with('customer:id,name')->latest('id')->get()
                ->filter(fn (CustomerPurchaseOrder $purchaseOrder) => $authorization->canAccessPurchaseOrder($actor, $purchaseOrder))
                ->map(fn (CustomerPurchaseOrder $purchaseOrder) => [
                    'id' => $purchaseOrder->id,
                    'external_po_number' => $purchaseOrder->external_po_number,
                    'customer_id' => $purchaseOrder->customer_id,
                    'customer' => $purchaseOrder->customer?->name,
                    'currency' => $purchaseOrder->currency,
                    'order_amount' => $purchaseOrder->order_amount,
                ])->values(),
            'today' => now()->toDateString(),
            'operationalReconciliations' => $reconciliationAuthorization->canReferenceInInvoice($actor)
                ? $reconciliationAuthorization->invoiceReferenceQuery($actor, $authorization->accessiblePurchaseOrdersQuery($actor)->distinct()->pluck('customer_id')->map(static fn ($id): int => (int) $id)->values()->all())->get(['id', 'reconciliation_uuid', 'customer_id'])->map(fn ($r) => ['id' => $r->id, 'reconciliation_uuid' => $r->reconciliation_uuid, 'customer_id' => $r->customer_id])->values()
                : [],
        ]);
    }

    public function show(CustomerInvoice $customerInvoice, Request $request, OperationalReconciliationAuthorization $reconciliationAuthorization): Response
    {
        Gate::authorize('view', $customerInvoice);
        $customerInvoice->load(['customer:id,name,customer_code', 'creator:id,name', 'purchaseOrders']);

        return Inertia::render('sales/customer-invoices/show', [
            'invoice' => $this->summary($customerInvoice) + [
                'customer_id' => $customerInvoice->customer_id,
                'created_by' => $customerInvoice->created_by,
                'customer_snapshot' => $customerInvoice->customer_snapshot,
                'billing_snapshot' => $customerInvoice->billing_snapshot,
                'invoice_snapshot' => $customerInvoice->invoice_snapshot,
                'purchase_orders' => $customerInvoice->purchaseOrders->map(function ($purchaseOrder): array {
                    $pivot = $purchaseOrder->getRelation('pivot');

                    return [
                        'id' => $purchaseOrder->id,
                        'external_po_number' => $purchaseOrder->external_po_number,
                        'snapshot' => $pivot instanceof CustomerInvoicePurchaseOrder ? $pivot->purchase_order_snapshot : null,
                    ];
                })->values(),
                'created_at' => $customerInvoice->created_at,
                'operational_reconciliations' => $reconciliationAuthorization->canReferenceInInvoice($request->user())
                    ? $customerInvoice->operationalReconciliations()->where('customer_id', $customerInvoice->customer_id)->get(['operational_reconciliations.id', 'reconciliation_uuid'])->map(fn ($r) => ['reconciliation_uuid' => $r->reconciliation_uuid])->values()
                    : [],
            ],
        ]);
    }

    public function store(StoreCustomerInvoiceRequest $request, CustomerInvoiceService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $invoice = $service->createDraft($request->validated(), $actor, $request);

        return to_route('sales.customer-invoices.show', $invoice)->with('status', 'Draft invoice berhasil dibuat.');
    }

    /** @return array<string, mixed> */
    private function summary(CustomerInvoice $invoice): array
    {
        return [
            'id' => $invoice->id,
            'invoice_uuid' => $invoice->invoice_uuid,
            'draft_date' => $invoice->getRawOriginal('draft_date'),
            'customer' => $invoice->customer?->name,
            'currency' => $invoice->currency,
            'total_amount' => $invoice->total_amount,
            'status' => $invoice->status,
            'created_by' => $invoice->creator?->name,
            'purchase_orders' => $invoice->purchaseOrders->map(fn ($purchaseOrder) => [
                'id' => $purchaseOrder->id,
                'external_po_number' => $purchaseOrder->external_po_number,
            ])->values(),
            'created_at' => $invoice->created_at,
        ];
    }
}
