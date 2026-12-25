<?php

namespace App\Http\Controllers;

use App\Http\Requests\CustomerPurchaseOrders\StoreCustomerPurchaseOrderRequest;
use App\Models\CustomerPurchaseOrder;
use App\Models\CustomerPurchaseOrderQuotation;
use App\Models\Quotation;
use App\Models\User;
use App\Services\CustomerAuthorization;
use App\Services\CustomerPurchaseOrderAuthorization;
use App\Services\CustomerPurchaseOrderService;
use App\Services\QuotationAuthorization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CustomerPurchaseOrderController extends Controller
{
    public function index(Request $request, CustomerPurchaseOrderAuthorization $authorization): Response
    {
        Gate::authorize('viewAny', CustomerPurchaseOrder::class);
        $validated = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $search = trim((string) ($validated['search'] ?? ''));
        $purchaseOrders = $authorization->visibleQuery($request->user())
            ->with(['customer:id,name', 'receiver:id,name', 'quotations:id,quotation_uuid,status,currency,total_amount'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->whereLike('external_po_number', "%{$search}%")
                        ->orWhereHas('customer', fn ($customerQuery) => $customerQuery->whereLike('name', "%{$search}%"))
                        ->orWhereHas('quotations', fn ($quotationQuery) => $quotationQuery->where('quotation_uuid', 'ilike', "%{$search}%"));
                });
            })
            ->latest('id')->paginate(15)->withQueryString()
            ->through(fn (CustomerPurchaseOrder $purchaseOrder) => $this->summary($purchaseOrder));

        return Inertia::render('sales/customer-pos/index', [
            'purchaseOrders' => $purchaseOrders,
            'canCreate' => $request->user()?->can('create', CustomerPurchaseOrder::class) ?? false,
            'filters' => ['search' => $search],
            'status' => ['recorded' => 'Dicatat'],
        ]);
    }

    public function create(Request $request, CustomerAuthorization $customers, QuotationAuthorization $quotations): Response
    {
        Gate::authorize('create', CustomerPurchaseOrder::class);
        $actor = $request->user();

        return Inertia::render('sales/customer-pos/create', [
            'customers' => $actor instanceof User && $customers->canViewAny($actor)
                ? $customers->visibleQuery($actor)->orderBy('name')->get(['id', 'name', 'customer_code'])
                : [],
            'quotations' => $actor instanceof User
                ? $quotations->visibleQuery($actor)->where('status', 'released')->with('customer:id,name')->latest('id')->get()->map(fn (Quotation $quotation) => [
                    'id' => $quotation->id,
                    'quotation_uuid' => $quotation->quotation_uuid,
                    'customer_id' => $quotation->customer_id,
                    'customer' => $quotation->customer?->name,
                    'status' => $quotation->status,
                    'currency' => $quotation->currency,
                    'total_amount' => $quotation->total_amount,
                ]) : [],
            'today' => now('Asia/Jakarta')->toDateString(),
        ]);
    }

    public function show(CustomerPurchaseOrder $customerPurchaseOrder): Response
    {
        Gate::authorize('view', $customerPurchaseOrder);

        return Inertia::render('sales/customer-pos/show', [
            'purchaseOrder' => $this->details($customerPurchaseOrder->load([
                'customer:id,name,customer_code',
                'receiver:id,name',
                'quotations:id,quotation_uuid,status,currency,total_amount,customer_id',
            ])),
        ]);
    }

    public function store(StoreCustomerPurchaseOrderRequest $request, CustomerPurchaseOrderService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $purchaseOrder = $service->create($request->validated(), $actor, $request);

        return to_route('sales.customer-pos.show', $purchaseOrder)->with('status', 'PO Customer berhasil dicatat.');
    }

    /** @return array<string, mixed> */
    private function summary(CustomerPurchaseOrder $purchaseOrder): array
    {
        return [
            'id' => $purchaseOrder->id,
            'external_po_number' => $purchaseOrder->external_po_number,
            'po_date' => $purchaseOrder->getRawOriginal('po_date'),
            'received_at' => $purchaseOrder->received_at,
            'customer' => $purchaseOrder->customer?->name,
            'currency' => $purchaseOrder->currency,
            'order_amount' => $purchaseOrder->order_amount,
            'quotation_count' => $purchaseOrder->quotations->count(),
            'status' => $purchaseOrder->status,
            'received_by' => $purchaseOrder->receiver?->name,
            'created_at' => $purchaseOrder->created_at,
        ];
    }

    /** @return array<string, mixed> */
    private function details(CustomerPurchaseOrder $purchaseOrder): array
    {
        return $this->summary($purchaseOrder) + [
            'customer_id' => $purchaseOrder->customer_id,
            'received_by_id' => $purchaseOrder->received_by,
            'customer_snapshot' => $purchaseOrder->customer_snapshot,
            'po_snapshot' => $purchaseOrder->po_snapshot,
            'quotations' => $purchaseOrder->quotations->map(function ($quotation): array {
                $pivot = $quotation->getRelation('pivot');

                return [
                    'id' => $quotation->id,
                    'quotation_uuid' => $quotation->quotation_uuid,
                    'status' => $quotation->status,
                    'currency' => $quotation->currency,
                    'total_amount' => $quotation->total_amount,
                    'pivot' => $pivot instanceof CustomerPurchaseOrderQuotation ? [
                        'quotation_snapshot' => $pivot->quotation_snapshot,
                        'amount_difference' => $pivot->amount_difference,
                    ] : null,
                ];
            })->values(),
            'created_at' => $purchaseOrder->created_at,
            'updated_at' => $purchaseOrder->updated_at,
        ];
    }
}
