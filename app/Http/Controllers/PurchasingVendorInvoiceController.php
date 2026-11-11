<?php

namespace App\Http\Controllers;

use App\Models\VendorInvoice;
use App\Services\PurchasingVendorInvoiceAuthorization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PurchasingVendorInvoiceController extends Controller
{
    public function index(Request $request, PurchasingVendorInvoiceAuthorization $authorization): Response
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

        return Inertia::render('purchasing/vendor-invoices/index', [
            'vendorInvoices' => $invoices,
            'filters' => ['search' => $search],
            'sharingPolicyAvailable' => $hasAccountingDataScope,
        ]);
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
