<?php

namespace App\Services;

use App\Models\PaymentRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PaymentRequestService
{
    public function __construct(
        private readonly PaymentRequestAuthorization $authorization,
        private readonly AuditLogService $auditLogService,
        private readonly VendorInvoiceAuthorization $invoiceAuthorization,
        private readonly PurchaseRequestAuthorization $purchaseRequestAuthorization,
    ) {}

    /** @param array<string, mixed> $data */
    public function createDraft(array $data, User $actor, ?Request $request = null): PaymentRequest
    {
        Gate::forUser($actor)->authorize('create', PaymentRequest::class);
        $departmentId = isset($data['department_id']) && $data['department_id'] !== '' ? (int) $data['department_id'] : null;
        $department = $this->authorization->resolveDepartment($actor, $departmentId);

        return DB::transaction(function () use ($data, $actor, $department, $request): PaymentRequest {
            $purchaseRequestIds = array_values(array_unique(array_map('intval', $data['purchase_request_ids'] ?? [])));
            $purchaseRequests = $this->purchaseRequestAuthorization->visibleQuery($actor)
                ->whereIn('status', ['draft', 'approved'])
                ->whereIn('id', $purchaseRequestIds)->lockForUpdate()->get();
            if (count($purchaseRequestIds) !== $purchaseRequests->count()) {
                throw ValidationException::withMessages([
                    'purchase_request_ids' => 'Purchase Request tidak tersedia atau tidak dapat direferensikan.',
                ]);
            }
            $invoiceIds = array_values(array_unique(array_map('intval', $data['vendor_invoice_ids'] ?? [])));
            sort($invoiceIds, SORT_NUMERIC);
            $invoices = $this->invoiceAuthorization->paymentRequestReferenceQuery($actor)
                ->whereIn('id', $invoiceIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            if (count($invoiceIds) !== $invoices->count()) {
                throw ValidationException::withMessages([
                    'vendor_invoice_ids' => 'Invoice Vendor tidak tersedia atau tidak dapat direferensikan.',
                ]);
            }
            foreach ($invoices as $invoice) {
                if (! $this->invoiceAuthorization->canReferenceForPaymentRequest($actor, $invoice)) {
                    throw ValidationException::withMessages([
                        'vendor_invoice_ids' => 'Invoice Vendor tidak tersedia atau tidak dapat direferensikan.',
                    ]);
                }
            }
            if ($invoices->contains(fn ($invoice): bool => $invoice->paymentRequests()->exists())) {
                throw ValidationException::withMessages([
                    'vendor_invoice_ids' => 'Invoice Vendor yang sudah digunakan dalam Payment Request tidak dapat digunakan kembali.',
                ]);
            }

            $amount = DB::selectOne(
                'select cast(? as numeric(20, 2)) as amount',
                [(string) $data['amount']],
            );
            if ($invoices->isNotEmpty()) {
                $vendorNames = $invoices->pluck('vendor_name_normalized')->unique();
                $supplierIds = $invoices->pluck('supplier_id')->filter()->unique();
                if ($vendorNames->count() !== 1 || $supplierIds->count() > 1) {
                    throw ValidationException::withMessages([
                        'vendor_invoice_ids' => 'Seluruh Invoice Vendor harus berasal dari vendor yang sama.',
                    ]);
                }

                if ($invoices->contains(fn ($invoice): bool => $invoice->currency !== $data['currency'])) {
                    throw ValidationException::withMessages([
                        'currency' => 'Mata uang Payment Request harus sama dengan mata uang seluruh Invoice Vendor yang dipilih.',
                    ]);
                }

                $invoiceVendorName = (string) $invoices->first()->vendor_name_normalized;
                if ($this->normalizeVendorName((string) $data['recipient']) !== $invoiceVendorName) {
                    throw ValidationException::withMessages([
                        'recipient' => 'Penerima harus sesuai dengan nama vendor pada Invoice Vendor yang dipilih.',
                    ]);
                }

                $invoiceTotal = DB::table('vendor_invoices')
                    ->whereIn('id', $invoiceIds)
                    ->selectRaw('COALESCE(SUM(amount), 0)::text AS total_amount')
                    ->value('total_amount');
                if ((string) ($amount->amount ?? '0.00') !== (string) $invoiceTotal) {
                    throw ValidationException::withMessages([
                        'amount' => 'Nominal Payment Request harus sama dengan total nominal Invoice Vendor yang dipilih ('.$invoiceTotal.').',
                    ]);
                }
            }

            $paymentRequest = PaymentRequest::query()->create([
                'request_uuid' => (string) Str::uuid(),
                'requester_id' => $actor->getKey(),
                'department_id' => $department->getKey(),
                'requester_name_snapshot' => $actor->name,
                'department_name_snapshot' => $department->name,
                'department_code_snapshot' => $department->code,
                'payment_purpose' => trim((string) $data['payment_purpose']),
                'recipient' => trim((string) $data['recipient']),
                'amount' => (string) ($amount->amount ?? '0.00'),
                'currency' => $data['currency'],
                'requested_at' => $data['requested_at'],
                'notes' => isset($data['notes']) ? trim((string) $data['notes']) : null,
                'status' => 'draft',
            ]);
            $paymentRequest->vendorInvoices()->sync($invoiceIds);
            $paymentRequest->purchaseRequests()->sync($purchaseRequestIds);

            $this->auditLogService->recordPaymentRequestDraftCreated($paymentRequest, $actor, $request);
            if ($purchaseRequestIds !== []) {
                $this->auditLogService->recordPaymentRequestPurchaseRequestsReferenced($paymentRequest, $purchaseRequestIds, $actor, $request);
            }
            if ($invoiceIds !== []) {
                $this->auditLogService->recordPaymentRequestInvoicesReferenced($paymentRequest, $invoiceIds, $actor, $request);
            }

            return $paymentRequest->load(['requester:id,name', 'department:id,name,code']);
        });
    }

    private function normalizeVendorName(string $vendorName): string
    {
        return mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', $vendorName)), 'UTF-8');
    }
}
