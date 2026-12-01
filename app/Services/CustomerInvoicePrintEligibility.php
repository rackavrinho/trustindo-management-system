<?php

namespace App\Services;

use App\Models\CustomerInvoice;
use App\Models\CustomerPurchaseOrder;
use App\Models\OperationalReconciliation;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class CustomerInvoicePrintEligibility
{
    public function __construct(
        private readonly TradingDocumentEligibility $tradingEligibility,
        private readonly OperationalReconciliationAuthorization $reconciliationAuthorization,
    ) {}

    /**
     * @return array{
     *     context: 'trading'|'trucking'|null,
     *     eligible: bool,
     *     notice: string|null,
     *     reconciliations: Collection<int, OperationalReconciliation>
     * }
     */
    public function resolve(CustomerInvoice $invoice, User $actor): array
    {
        $empty = new Collection;
        if ($invoice->status !== 'draft') {
            return ['context' => null, 'eligible' => false, 'notice' => null, 'reconciliations' => $empty];
        }

        $invoice->loadMissing(['purchaseOrders.quotations', 'operationalReconciliations']);
        $purchaseOrders = $invoice->purchaseOrders;
        $poContext = $this->tradingEligibility->customerInvoicePurchaseOrderContext($invoice);
        if ($purchaseOrders->isEmpty() || $poContext === null) {
            return ['context' => null, 'eligible' => false, 'notice' => $this->canExplain($actor) ? 'Klasifikasi Customer PO belum konsisten untuk preview dokumen.' : null, 'reconciliations' => $empty];
        }

        $reconciliations = $invoice->operationalReconciliations;
        if ($reconciliations->isEmpty()) {
            if ($poContext === 'trading') {
                foreach ($purchaseOrders as $purchaseOrder) {
                    foreach ($purchaseOrder->quotations as $quotation) {
                        if ($quotation->status !== 'released'
                            || $quotation->trading_calculation_id === null
                            || $quotation->trucking_calculation_id !== null
                            || (int) $quotation->customer_id !== (int) $invoice->customer_id) {
                            return ['context' => null, 'eligible' => false, 'notice' => 'Klasifikasi Customer PO belum konsisten untuk preview dokumen.', 'reconciliations' => $empty];
                        }
                    }
                }

                return ['context' => 'trading', 'eligible' => true, 'notice' => null, 'reconciliations' => $empty];
            }

            return [
                'context' => $this->canExplain($actor) ? 'trucking' : null,
                'eligible' => false,
                'notice' => $this->canExplain($actor) ? 'Preview Invoice Trucking memerlukan referensi Rekonsil Operational yang sah.' : null,
                'reconciliations' => $empty,
            ];
        }

        if ($poContext !== 'trucking') {
            return ['context' => null, 'eligible' => false, 'notice' => $this->canExplain($actor) ? 'Referensi Customer PO dan Rekonsil memiliki konteks yang bertentangan; preview tidak tersedia.' : null, 'reconciliations' => $empty];
        }

        if (! $this->canExplain($actor)) {
            return ['context' => null, 'eligible' => false, 'notice' => null, 'reconciliations' => $empty];
        }

        foreach ($purchaseOrders as $purchaseOrder) {
            foreach ($purchaseOrder->quotations as $quotation) {
                if ($quotation->status !== 'released'
                    || $quotation->trucking_calculation_id === null
                    || $quotation->trading_calculation_id !== null
                    || (int) $quotation->customer_id !== (int) $invoice->customer_id) {
                    return ['context' => null, 'eligible' => false, 'notice' => 'Referensi Customer PO dan Rekonsil memiliki konteks yang bertentangan; preview tidak tersedia.', 'reconciliations' => $empty];
                }
            }
        }

        if ($reconciliations->contains(fn (OperationalReconciliation $reconciliation): bool => (int) $reconciliation->customer_id !== (int) $invoice->customer_id)) {
            return ['context' => null, 'eligible' => false, 'notice' => 'Referensi dokumen tidak konsisten; preview tidak tersedia.', 'reconciliations' => $empty];
        }

        $reconciliationIds = $reconciliations->modelKeys();
        $authorizedReconciliations = $this->reconciliationAuthorization
            ->invoiceReferenceQuery($actor, [(int) $invoice->customer_id])
            ->whereKey($reconciliationIds)
            ->with(['deliveryNotes.operationalSchedule.quotation'])
            ->get();

        if ($authorizedReconciliations->count() !== count($reconciliationIds)) {
            return ['context' => null, 'eligible' => false, 'notice' => 'Referensi dokumen tidak konsisten atau tidak diizinkan; preview tidak tersedia.', 'reconciliations' => $empty];
        }

        $poQuotationIds = $purchaseOrders->flatMap(fn (CustomerPurchaseOrder $purchaseOrder) => $purchaseOrder->quotations->pluck('id'))
            ->map(static fn ($id): int => (int) $id)->unique()->sort()->values()->all();
        $reconciliationQuotationIds = [];

        foreach ($authorizedReconciliations as $reconciliation) {
            if ($reconciliation->deliveryNotes->isEmpty()) {
                return ['context' => null, 'eligible' => false, 'notice' => 'Referensi dokumen tidak konsisten; preview tidak tersedia.', 'reconciliations' => $empty];
            }

            foreach ($reconciliation->deliveryNotes as $deliveryNote) {
                $schedule = $deliveryNote->operationalSchedule;
                $quotation = $schedule?->quotation;
                if ($schedule === null
                    || $quotation === null
                    || (int) $deliveryNote->customer_id !== (int) $invoice->customer_id
                    || (int) $quotation->customer_id !== (int) $invoice->customer_id
                    || $quotation->status !== 'released'
                    || $quotation->trucking_calculation_id === null
                    || $quotation->trading_calculation_id !== null) {
                    return ['context' => null, 'eligible' => false, 'notice' => 'Referensi dokumen tidak konsisten; preview tidak tersedia.', 'reconciliations' => $empty];
                }

                $reconciliationQuotationIds[] = (int) $quotation->getKey();
            }
        }

        $reconciliationQuotationIds = array_values(array_unique($reconciliationQuotationIds));
        sort($reconciliationQuotationIds);
        if ($poQuotationIds === [] || $poQuotationIds !== $reconciliationQuotationIds) {
            return ['context' => null, 'eligible' => false, 'notice' => 'Quotation pada Customer PO dan Schedule tidak cocok; preview tidak tersedia.', 'reconciliations' => $empty];
        }

        return ['context' => 'trucking', 'eligible' => true, 'notice' => null, 'reconciliations' => $authorizedReconciliations];
    }

    private function canExplain(User $actor): bool
    {
        return $this->reconciliationAuthorization->canReferenceInInvoice($actor);
    }
}
