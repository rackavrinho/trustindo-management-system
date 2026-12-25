<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\CustomerPurchaseOrder;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CustomerInvoiceService
{
    public function __construct(
        private readonly CustomerInvoiceAuthorization $authorization,
        private readonly AuditLogService $auditLogService,
        private readonly OperationalReconciliationAuthorization $reconciliationAuthorization,
    ) {}

    /** @param array<string, mixed> $data */
    public function createDraft(array $data, User $actor, ?Request $request = null): CustomerInvoice
    {
        Gate::forUser($actor)->authorize('create', CustomerInvoice::class);

        return DB::transaction(function () use ($data, $actor, $request): CustomerInvoice {
            $purchaseOrder = CustomerPurchaseOrder::query()->whereKey((int) $data['customer_purchase_order_id'])->lockForUpdate()->firstOrFail();
            if (! $this->authorization->canAccessPurchaseOrder($actor, $purchaseOrder)) {
                abort(403);
            }

            if (DB::table('customer_invoice_purchase_order')->where('customer_purchase_order_id', $purchaseOrder->getKey())->exists()) {
                throw ValidationException::withMessages([
                    'customer_purchase_order_id' => 'PO ini sudah digunakan oleh Customer Invoice dan tidak dapat ditagihkan kembali.',
                ]);
            }

            if (! $this->authorization->hasValidDeliveryEvidence($purchaseOrder)) {
                throw ValidationException::withMessages([
                    'customer_purchase_order_id' => 'PO belum memiliki bukti pengiriman recorded yang valid untuk Trading atau Trucking.',
                ]);
            }

            if ((int) $purchaseOrder->customer_id !== (int) $data['customer_id']) {
                throw ValidationException::withMessages([
                    'customer_id' => 'Customer invoice harus sama dengan Customer pada PO.',
                ]);
            }

            if ($purchaseOrder->currency !== $data['currency']) {
                throw ValidationException::withMessages([
                    'currency' => 'Mata uang draft invoice harus sama dengan mata uang PO.',
                ]);
            }

            $customer = Customer::query()->findOrFail((int) $purchaseOrder->customer_id);
            $poSnapshot = [
                'customer_purchase_order_id' => $purchaseOrder->getKey(),
                'external_po_number' => $purchaseOrder->external_po_number,
                'po_date' => $purchaseOrder->getRawOriginal('po_date'),
                'status_at_draft' => $purchaseOrder->status,
                'currency' => $purchaseOrder->currency,
                'order_amount_reference' => $purchaseOrder->order_amount,
            ];
            $billingSnapshot = [
                'customer_id' => $customer->getKey(),
                'customer_code' => $customer->customer_code,
                'customer_name' => $customer->name,
                'purchase_order_number' => $purchaseOrder->external_po_number,
                'purchase_order_date' => $purchaseOrder->getRawOriginal('po_date'),
                'currency' => $purchaseOrder->currency,
                'amount_reference' => $purchaseOrder->order_amount,
                'billing_eligibility' => 'not_assessed',
            ];
            $invoiceSnapshot = [
                'draft_date' => $data['draft_date'],
                'status' => 'draft',
                'amount_source' => 'customer_purchase_orders.order_amount',
                'billability_assessment' => 'not_assessed',
                'delivery_evidence_reviewed' => false,
            ];

            $invoice = CustomerInvoice::create([
                'invoice_uuid' => (string) Str::uuid(),
                'customer_id' => $customer->getKey(),
                'created_by' => $actor->getKey(),
                'draft_date' => $data['draft_date'],
                'currency' => $purchaseOrder->currency,
                // Preserve the PO amount as a reference; no markup, tax, discount, or billability is recalculated.
                'total_amount' => $purchaseOrder->order_amount,
                'status' => 'draft',
                'customer_snapshot' => [
                    'customer_id' => $customer->getKey(),
                    'customer_code' => $customer->customer_code,
                    'name' => $customer->name,
                ],
                'billing_snapshot' => $billingSnapshot,
                'invoice_snapshot' => $invoiceSnapshot,
            ]);

            $invoice->purchaseOrders()->attach([
                $purchaseOrder->getKey() => [
                    'purchase_order_snapshot' => $poSnapshot,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);

            $reconciliationIds = array_values(array_unique(array_map('intval', $data['operational_reconciliation_ids'] ?? [])));
            if ($reconciliationIds !== []) {
                if (! $this->reconciliationAuthorization->canReferenceInInvoice($actor)) {
                    abort(403);
                }
                $reconciliations = $this->reconciliationAuthorization
                    ->invoiceReferenceQuery($actor, [$customer->getKey()])
                    ->whereIn('id', $reconciliationIds)
                    ->get();
                if ($reconciliations->count() !== count($reconciliationIds)) {
                    throw ValidationException::withMessages(['operational_reconciliation_ids' => 'Rekonsil harus sesuai Customer pada Invoice.']);
                }
                $invoice->operationalReconciliations()->attach($reconciliationIds);
            }

            $this->auditLogService->recordCustomerInvoiceDraftCreated($invoice, $actor, $request, $reconciliationIds);

            return $invoice->load('purchaseOrders');
        });
    }
}
