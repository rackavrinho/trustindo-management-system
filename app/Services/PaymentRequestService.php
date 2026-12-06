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
            $invoices = $this->invoiceAuthorization->paymentRequestSelectableQuery($actor)
                ->whereIn('id', $invoiceIds)->lockForUpdate()->get();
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
            $amount = DB::selectOne(
                'select cast(? as numeric(20, 2)) as amount',
                [(string) $data['amount']],
            );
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
}
