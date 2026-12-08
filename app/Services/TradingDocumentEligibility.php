<?php

namespace App\Services;

use App\Models\CustomerInvoice;
use App\Models\CustomerPurchaseOrder;
use App\Models\Quotation;

class TradingDocumentEligibility
{
    public function customerPurchaseOrderContext(CustomerPurchaseOrder $purchaseOrder): ?string
    {
        $quotations = $purchaseOrder->quotations;
        if ($quotations->isEmpty()) {
            return null;
        }

        $contexts = $quotations->map(static function (Quotation $quotation): ?string {
            if ($quotation->trading_calculation_id !== null && $quotation->trucking_calculation_id === null) {
                return 'trading';
            }

            if ($quotation->trucking_calculation_id !== null && $quotation->trading_calculation_id === null) {
                return 'trucking';
            }

            return null;
        });

        return $contexts->contains(null) || $contexts->unique()->count() !== 1
            ? null
            : $contexts->first();
    }

    public function customerPurchaseOrderIsTrading(CustomerPurchaseOrder $purchaseOrder): bool
    {
        return $this->customerPurchaseOrderContext($purchaseOrder) === 'trading';
    }

    public function customerInvoicePurchaseOrderContext(CustomerInvoice $invoice): ?string
    {
        $purchaseOrders = $invoice->purchaseOrders;
        if ($purchaseOrders->isEmpty() || $purchaseOrders->contains(fn (CustomerPurchaseOrder $purchaseOrder): bool => (int) $purchaseOrder->customer_id !== (int) $invoice->customer_id)) {
            return null;
        }

        $contexts = $purchaseOrders->map(fn (CustomerPurchaseOrder $purchaseOrder): ?string => $this->customerPurchaseOrderContext($purchaseOrder));

        return $contexts->contains(null) || $contexts->unique()->count() !== 1
            ? null
            : $contexts->first();
    }

    public function customerInvoiceIsTrading(CustomerInvoice $invoice): bool
    {
        return $this->customerInvoicePurchaseOrderContext($invoice) === 'trading';
    }
}
