<?php

namespace App\Http\Controllers;

use App\Http\Requests\CustomerInvoices\StoreCustomerInvoiceRequest;
use App\Models\CustomerInvoice;
use App\Models\CustomerInvoicePurchaseOrder;
use App\Models\CustomerPurchaseOrder;
use App\Models\OperationalReconciliation;
use App\Models\User;
use App\Services\CustomerInvoiceAuthorization;
use App\Services\CustomerInvoicePrintEligibility;
use App\Services\CustomerInvoiceService;
use App\Services\OperationalReconciliationAuthorization;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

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
            'purchaseOrders' => $authorization->eligiblePurchaseOrdersQuery($actor)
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
            'today' => now('Asia/Jakarta')->toDateString(),
            'operationalReconciliations' => $reconciliationAuthorization->canReferenceInInvoice($actor)
                ? $reconciliationAuthorization->invoiceReferenceQuery($actor, $authorization->accessiblePurchaseOrdersQuery($actor)->distinct()->pluck('customer_id')->map(static fn ($id): int => (int) $id)->values()->all())->get(['id', 'reconciliation_uuid', 'customer_id'])->map(fn ($r) => ['id' => $r->id, 'reconciliation_uuid' => $r->reconciliation_uuid, 'customer_id' => $r->customer_id])->values()
                : [],
        ]);
    }

    public function show(
        CustomerInvoice $customerInvoice,
        Request $request,
        OperationalReconciliationAuthorization $reconciliationAuthorization,
        CustomerInvoicePrintEligibility $printEligibility,
    ): Response {
        Gate::authorize('view', $customerInvoice);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $customerInvoice->load(['customer:id,name,customer_code', 'creator:id,name', 'purchaseOrders']);
        $printDecision = $printEligibility->resolve($customerInvoice, $actor);
        $visibleReconciliations = collect();
        if ($reconciliationAuthorization->canReferenceInInvoice($actor)) {
            $visibleReconciliations = $reconciliationAuthorization
                ->invoiceReferenceQuery($actor, [(int) $customerInvoice->customer_id])
                ->whereKey($customerInvoice->operationalReconciliations()->pluck('operational_reconciliations.id'))
                ->get(['id', 'reconciliation_uuid']);
        }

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
                'operational_reconciliations' => $visibleReconciliations->map(fn ($r) => ['reconciliation_uuid' => $r->reconciliation_uuid])->values(),
            ],
            'printPreviewContext' => $printDecision['eligible'] ? $printDecision['context'] : null,
            'printPreviewNotice' => $printDecision['notice'],
        ]);
    }

    public function printPreview(CustomerInvoice $customerInvoice, CustomerInvoicePrintEligibility $printEligibility, Request $request): HttpResponse
    {
        Gate::authorize('view', $customerInvoice);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $decision = $printEligibility->resolve($customerInvoice, $actor);
        abort_unless($decision['eligible'] && $decision['context'] === 'trading', 404);
        $customerInvoice->load(['customer', 'purchaseOrders']);
        $response = Inertia::render('documents/sales-customer-invoice-print', $this->invoicePrintProps($customerInvoice, new Collection))->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        $response->headers->set('Pragma', 'no-cache');

        return $response;
    }

    public function printTruckingPreview(CustomerInvoice $customerInvoice, CustomerInvoicePrintEligibility $printEligibility, Request $request): HttpResponse
    {
        Gate::authorize('view', $customerInvoice);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $decision = $printEligibility->resolve($customerInvoice, $actor);
        abort_unless($decision['eligible'] && $decision['context'] === 'trucking', 404);
        $customerInvoice->load(['customer', 'purchaseOrders']);

        $response = Inertia::render('documents/sales-customer-invoice-trucking-print', $this->invoicePrintProps($customerInvoice, $decision['reconciliations']))
            ->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        $response->headers->set('Pragma', 'no-cache');

        return $response;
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

    /**
     * @param  Collection<int, OperationalReconciliation>  $reconciliations
     * @return array{company: array{name: string, address: ?string, email: ?string, phone: ?string, logoUrl: string}, document: array<string, mixed>, template: array{heading: string, introduction: ?string, footer: ?string}}
     */
    private function invoicePrintProps(CustomerInvoice $customerInvoice, Collection $reconciliations): array
    {
        $profile = DB::table('company_profiles')->select(['name', 'address', 'email', 'phone', 'document_logo_path', 'version'])->find(1);
        abort_unless($profile instanceof \stdClass, 404);

        $purchaseOrders = $customerInvoice->purchaseOrders->map(function (CustomerPurchaseOrder $purchaseOrder): array {
            $snapshot = $purchaseOrder->getRelation('pivot') instanceof CustomerInvoicePurchaseOrder
                ? $purchaseOrder->getRelation('pivot')->purchase_order_snapshot
                : null;

            return [
                'number' => data_get($snapshot, 'external_po_number') ?? $purchaseOrder->external_po_number,
                'date' => data_get($snapshot, 'po_date'),
                'amountReference' => data_get($snapshot, 'order_amount_reference'),
                'currency' => data_get($snapshot, 'currency'),
            ];
        })->values();

        return [
            'company' => [
                'name' => $profile->name,
                'address' => $profile->address,
                'email' => $profile->email,
                'phone' => $profile->phone,
                'logoUrl' => $this->documentLogoUrl($profile->document_logo_path, (int) $profile->version),
            ],
            'template' => $this->activeInvoiceTemplate(),
            'document' => [
                'id' => $customerInvoice->id,
                'reference' => $customerInvoice->invoice_uuid,
                'date' => $customerInvoice->getRawOriginal('draft_date'),
                'customer' => data_get($customerInvoice->customer_snapshot, 'name')
                    ?? data_get($customerInvoice->billing_snapshot, 'customer_name')
                    ?? $customerInvoice->customer?->name,
                'customerCode' => data_get($customerInvoice->customer_snapshot, 'customer_code')
                    ?? data_get($customerInvoice->billing_snapshot, 'customer_code'),
                'currency' => $customerInvoice->currency,
                'totalAmount' => $customerInvoice->getRawOriginal('total_amount'),
                'purchaseOrders' => $purchaseOrders,
                'reconciliations' => $reconciliations->map(fn (OperationalReconciliation $reconciliation): array => [
                    'reference' => $reconciliation->reconciliation_uuid,
                ])->values(),
            ],
        ];
    }

    private function documentLogoUrl(?string $path, int $version): string
    {
        $fallback = asset('brand/trustindo-logo-v2.jpeg');
        if (! is_string($path)
            || ! str_starts_with($path, 'company/document-logos/')
            || str_contains($path, '..')
            || str_contains($path, '\\')
            || str_contains($path, "\0")) {
            return $fallback;
        }

        try {
            $disk = Storage::disk('public');
            if (! $disk->exists($path) || $disk->size($path) > 2 * 1024 * 1024) {
                return $fallback;
            }
            $image = @getimagesizefromstring($disk->get($path));
            if (! is_array($image) || ! in_array($image['mime'], ['image/png', 'image/jpeg', 'image/webp'], true)) {
                return $fallback;
            }

            return $disk->url($path).'?v='.rawurlencode((string) $version);
        } catch (\Throwable) {
            return $fallback;
        }
    }

    /** @return array{heading: string, introduction: ?string, footer: ?string} */
    private function activeInvoiceTemplate(): array
    {
        $defaults = ['heading' => 'Draft Invoice', 'introduction' => null, 'footer' => null];
        $template = DB::table('document_templates')->where('type', 'INVOICE')->first(['id', 'version']);
        if (! $template instanceof \stdClass || (int) $template->version < 1) {
            return $defaults;
        }

        $json = DB::table('document_template_versions')
            ->where('document_template_id', $template->id)
            ->where('version', $template->version)
            ->value('content');
        if (! is_string($json)) {
            return $defaults;
        }

        try {
            $content = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $defaults;
        }
        if (! is_array($content)) {
            return $defaults;
        }

        return [
            'heading' => is_string($content['heading'] ?? null) ? $content['heading'] : $defaults['heading'],
            'introduction' => is_string($content['introduction'] ?? null) ? $content['introduction'] : null,
            'footer' => is_string($content['footer'] ?? null) ? $content['footer'] : null,
        ];
    }
}
