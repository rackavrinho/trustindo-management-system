<?php

namespace App\Policies;

use App\Models\User;
use App\Models\VendorInvoice;
use App\Services\PurchaseRequestAuthorization;
use App\Services\PurchasingVendorInvoiceAuthorization;
use App\Services\SupplierAuthorization;
use App\Services\VendorInvoiceAuthorization;

class PurchasingVendorInvoicePolicy
{
    public function __construct(
        private readonly PurchasingVendorInvoiceAuthorization $purchasingAuthorization,
        private readonly VendorInvoiceAuthorization $invoiceAuthorization,
        private readonly SupplierAuthorization $supplierAuthorization,
        private readonly PurchaseRequestAuthorization $departmentAuthorization,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->purchasingAuthorization->canOpen($user);
    }

    public function view(User $user, VendorInvoice $invoice): bool
    {
        return $this->purchasingAuthorization->canOpen($user)
            && ($this->invoiceAuthorization->canView($user, $invoice) || $invoice->requester_id === $user->getKey());
    }

    public function create(User $user): bool
    {
        return $user->is_active
            && $user->hasPermission('purchasing.vendor_invoices.create')
            && $this->supplierAuthorization->canViewAny($user)
            && $user->hasDepartmentAccess('PURCHASING')
            && (! $user->hasRole('super_admin')
                || $this->departmentAuthorization->activeDepartment($user)?->code === 'PURCHASING');
    }
}
