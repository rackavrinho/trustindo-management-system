<?php

namespace App\Http\Controllers;

use App\Models\CustomerInvoice;
use App\Models\CustomerInvoicePurchaseOrder;
use App\Services\CustomerInvoiceAuthorization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AccountingCustomerInvoiceController extends Controller
{
    public function index(Request $request, CustomerInvoiceAuthorization $authorization): Response
    {
        Gate::authorize('viewAnyForAccounting', CustomerInvoice::class);
        $validated = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $search = trim((string) ($validated['search'] ?? ''));
        $invoices = $authorization->accountingVisibleQuery($request->user())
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

        return Inertia::render('accounting/customer-invoices/index', [
            'invoices' => $invoices,
            'filters' => ['search' => $search],
        ]);
    }

    public function show(CustomerInvoice $customerInvoice): Response
    {
        Gate::authorize('viewForAccounting', $customerInvoice);
        $customerInvoice->load(['customer:id,name', 'creator:id,name', 'purchaseOrders']);

        return Inertia::render('accounting/customer-invoices/show', [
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
            ],
        ]);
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
