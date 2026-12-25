<?php

namespace App\Http\Controllers;

use App\Http\Requests\VendorInvoices\StoreVendorInvoiceRequest;
use App\Models\User;
use App\Models\VendorInvoice;
use App\Services\PurchaseRequestAuthorization;
use App\Services\VendorInvoiceAuthorization;
use App\Services\VendorInvoiceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class VendorInvoiceController extends Controller
{
    public function index(Request $request, VendorInvoiceAuthorization $authorization, PurchaseRequestAuthorization $departmentAuthorization): Response
    {
        Gate::authorize('viewAny', VendorInvoice::class);
        $validated = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $search = trim((string) ($validated['search'] ?? ''));
        $invoices = $authorization->visibleQuery($request->user())
            ->where('status', 'draft')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('invoice_uuid', 'ilike', "%{$search}%")
                        ->orWhere('vendor_name', 'ilike', "%{$search}%")
                        ->orWhere('vendor_invoice_number', 'ilike', "%{$search}%")
                        ->orWhere('department_name_snapshot', 'ilike', "%{$search}%");
                });
            })
            ->latest('id')->paginate(15)->withQueryString()
            ->through(fn (VendorInvoice $invoice) => $this->summary($invoice));

        $actor = $request->user();

        return Inertia::render('accounting/vendor-invoices/index', [
            'vendorInvoices' => $invoices,
            'filters' => ['search' => $search],
            'canCreate' => $actor?->can('create', VendorInvoice::class) ?? false,
            'positionAssignmentRequired' => $actor?->hasRole('super_admin')
                && $departmentAuthorization->activeDepartment($actor)?->code !== 'ACC',
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', VendorInvoice::class);

        return Inertia::render('accounting/vendor-invoices/create', ['today' => now('Asia/Jakarta')->toDateString()]);
    }

    public function show(VendorInvoice $vendorInvoice): Response
    {
        Gate::authorize('view', $vendorInvoice);

        return Inertia::render('accounting/vendor-invoices/show', [
            'vendorInvoice' => $this->summary($vendorInvoice) + [
                'requester_id' => $vendorInvoice->requester_id,
                'department_id' => $vendorInvoice->department_id,
                'requester_name_snapshot' => $vendorInvoice->requester_name_snapshot,
                'department_name_snapshot' => $vendorInvoice->department_name_snapshot,
                'department_code_snapshot' => $vendorInvoice->department_code_snapshot,
                'description' => $vendorInvoice->description,
                'created_at' => $vendorInvoice->created_at,
                'vendor_purchase_orders' => $vendorInvoice->vendorPurchaseOrders()->get(['vendor_purchase_orders.id', 'purchase_order_uuid', 'supplier_name_snapshot', 'status']),
                'goods_receipts' => $vendorInvoice->goodsReceipts()->get(['vendor_goods_receipts.id', 'receipt_uuid', 'vendor_purchase_order_id', 'status']),
            ],
        ]);
    }

    public function store(StoreVendorInvoiceRequest $request, VendorInvoiceService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $invoice = $service->createDraft($request->validated(), $actor, $request);

        return to_route('accounting.vendor-invoices.show', $invoice)
            ->with('status', 'Draft Invoice Vendor berhasil disimpan.');
    }

    /** @return array<string, mixed> */
    private function summary(VendorInvoice $invoice): array
    {
        return [
            'id' => $invoice->id,
            'invoice_uuid' => $invoice->invoice_uuid,
            'vendor_name' => $invoice->vendor_name,
            'vendor_invoice_number' => $invoice->vendor_invoice_number,
            'invoice_date' => $invoice->getRawOriginal('invoice_date'),
            'amount' => $invoice->amount,
            'currency' => $invoice->currency,
            'requester' => $invoice->requester_name_snapshot,
            'department' => $invoice->department_name_snapshot,
            'department_code' => $invoice->department_code_snapshot,
            'status' => $invoice->status,
            'created_at' => $invoice->created_at,
        ];
    }
}
