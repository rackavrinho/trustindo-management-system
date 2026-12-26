<?php

namespace App\Http\Controllers;

use App\Http\Requests\VendorInvoices\StoreVendorInvoiceRequest;
use App\Models\User;
use App\Models\VendorInvoice;
use App\Services\PurchaseRequestAuthorization;
use App\Services\PurchasingVendorInvoiceAuthorization;
use App\Services\SupplierAuthorization;
use App\Services\VendorGoodsReceiptAuthorization;
use App\Services\VendorInvoiceService;
use App\Services\VendorPurchaseOrderAuthorization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PurchasingVendorInvoiceController extends Controller
{
    public function index(Request $request, PurchasingVendorInvoiceAuthorization $authorization, PurchaseRequestAuthorization $departmentAuthorization): Response
    {
        Gate::authorize('viewAnyPurchasing', VendorInvoice::class);

        $validated = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $search = trim((string) ($validated['search'] ?? ''));
        $invoices = $authorization->visibleQuery($request->user())
            ->where('status', 'draft')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('invoice_uuid', 'ilike', "%{$search}%")
                        ->orWhere('vendor_name', 'ilike', "%{$search}%")
                        ->orWhere('vendor_invoice_number', 'ilike', "%{$search}%");
                });
            })
            ->latest('id')->paginate(15)->withQueryString()
            ->through(fn (VendorInvoice $invoice) => $this->summary($invoice));

        $actor = $request->user();
        $hasAccountingDataScope = $actor !== null && $authorization->hasAccountingDataScope($actor);
        $positionAssignmentRequired = $actor?->hasRole('super_admin')
            && $departmentAuthorization->activeDepartment($actor)?->code !== 'PURCHASING';
        $canCreate = $actor?->can('createPurchasingVendorInvoice') ?? false;

        return Inertia::render('purchasing/vendor-invoices/index', [
            'vendorInvoices' => $invoices,
            'filters' => ['search' => $search],
            'sharingPolicyAvailable' => $hasAccountingDataScope,
            'canCreate' => $canCreate,
            'positionAssignmentRequired' => $positionAssignmentRequired,
            'createAccessRequired' => $actor?->hasRole('super_admin') && ! $canCreate && ! $positionAssignmentRequired,
        ]);
    }

    public function create(Request $request, VendorPurchaseOrderAuthorization $purchaseOrders, VendorGoodsReceiptAuthorization $receipts, SupplierAuthorization $supplierAuthorization): Response|RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $authorization = Gate::inspect('createPurchasingVendorInvoice');
        if (! $authorization->allowed()) {
            if ($actor->hasRole('super_admin')) {
                return to_route('purchasing.vendor-invoices.index')
                    ->with('warning', $authorization->message() ?: 'Periksa jabatan aktif dan akses modul Purchasing untuk membuat Invoice Vendor.');
            }

            $authorization->authorize();
        }

        $orders = $purchaseOrders->visibleQuery($actor)->where('status', 'released')->orderByDesc('id')->get(['id', 'supplier_id', 'purchase_order_uuid', 'supplier_name_snapshot']);
        $orderIds = $orders->modelKeys();
        $receiptRows = $receipts->visibleQuery($actor)->whereIn('vendor_purchase_order_id', $orderIds)->with('purchaseOrder:id,purchase_order_uuid')->get(['id', 'receipt_uuid', 'vendor_purchase_order_id', 'status']);

        return Inertia::render('purchasing/vendor-invoices/create', [
            'today' => now('Asia/Jakarta')->toDateString(),
            'purchaseOrders' => $orders,
            'goodsReceipts' => $receiptRows->map(fn ($receipt) => ['id' => $receipt->id, 'receipt_uuid' => $receipt->receipt_uuid, 'purchase_order_id' => $receipt->vendor_purchase_order_id, 'status' => $receipt->status]),
            'suppliers' => $supplierAuthorization->visibleQuery($actor)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(StoreVendorInvoiceRequest $request, VendorInvoiceService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $invoice = $service->createDraft($request->validated(), $actor, $request);

        return to_route('purchasing.vendor-invoices.show', $invoice)->with('status', 'Draft Invoice Vendor berhasil disimpan.');
    }

    public function show(Request $request, VendorInvoice $vendorInvoice): Response
    {
        Gate::authorize('viewPurchasing', $vendorInvoice);

        return Inertia::render('purchasing/vendor-invoices/show', [
            'vendorInvoice' => $this->summary($vendorInvoice) + [
                'description' => $vendorInvoice->description,
                'requester' => $vendorInvoice->requester_name_snapshot,
                'department' => $vendorInvoice->department_name_snapshot,
                'created_at' => $vendorInvoice->created_at,
                'vendor_purchase_orders' => $vendorInvoice->vendorPurchaseOrders()->get(['vendor_purchase_orders.id', 'purchase_order_uuid', 'supplier_name_snapshot', 'status']),
                'goods_receipts' => $vendorInvoice->goodsReceipts()->get(['vendor_goods_receipts.id', 'receipt_uuid', 'vendor_purchase_order_id', 'status']),
            ],
        ]);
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
            'department_code' => $invoice->department_code_snapshot,
            'status' => $invoice->status,
            'created_at' => $invoice->created_at,
        ];
    }
}
