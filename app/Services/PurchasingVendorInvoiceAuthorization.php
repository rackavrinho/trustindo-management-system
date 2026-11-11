<?php

namespace App\Services;

use App\Models\User;
use App\Models\VendorInvoice;
use Illuminate\Database\Eloquent\Builder;

/**
 * Separates access to the Purchasing page from access to Accounting invoice data.
 * The query always delegates to the existing Accounting authorization scope.
 */
class PurchasingVendorInvoiceAuthorization
{
    public function __construct(
        private readonly PurchaseRequestAuthorization $departmentAuthorization,
        private readonly VendorInvoiceAuthorization $invoiceAuthorization,
    ) {}

    public function canOpen(User $user): bool
    {
        if (! $user->is_active) {
            return false;
        }

        if ($user->hasRole('super_admin')) {
            return $this->invoiceAuthorization->canViewAny($user);
        }

        return $user->hasPermission('purchasing.vendor_invoices.view')
            && $this->departmentAuthorization->activeDepartment($user)?->code === 'PURCHASING';
    }

    /** @return Builder<VendorInvoice> */
    public function visibleQuery(User $user): Builder
    {
        if (! $this->canOpen($user)) {
            return VendorInvoice::query()->whereRaw('1 = 0');
        }

        // This may be an empty scope for Purchasing staff. The new permission
        // intentionally does not grant any access that Accounting has not granted.
        return $this->invoiceAuthorization->visibleQuery($user);
    }

    public function hasAccountingDataScope(User $user): bool
    {
        return $this->invoiceAuthorization->canViewAny($user);
    }
}
