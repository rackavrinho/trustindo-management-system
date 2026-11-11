<?php

namespace App\Policies;

use App\Models\User;
use App\Models\VendorInvoice;
use App\Services\PurchasingVendorInvoiceAuthorization;
use App\Services\VendorInvoiceAuthorization;

class PurchasingVendorInvoicePolicy
{
    public function __construct(
        private readonly PurchasingVendorInvoiceAuthorization $purchasingAuthorization,
        private readonly VendorInvoiceAuthorization $invoiceAuthorization,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->purchasingAuthorization->canOpen($user);
    }

    public function view(User $user, VendorInvoice $invoice): bool
    {
        return $this->purchasingAuthorization->canOpen($user)
            && $this->invoiceAuthorization->canView($user, $invoice);
    }
}
