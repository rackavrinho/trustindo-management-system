<?php

namespace App\Policies;

use App\Models\User;
use App\Models\VendorInvoice;
use App\Services\PurchaseRequestAuthorization;
use App\Services\PurchasingVendorInvoiceAuthorization;
use App\Services\SupplierAuthorization;
use App\Services\VendorInvoiceAuthorization;
use Illuminate\Auth\Access\Response;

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

    public function create(User $user): Response
    {
        if (! $user->is_active) {
            return Response::deny('Akun tidak aktif dan tidak dapat membuat Invoice Vendor.');
        }

        if (! $user->hasPermission('purchasing.vendor_invoices.create')) {
            return Response::deny('Akses modul Purchasing dan izin membuat Invoice Vendor belum tersedia untuk akun ini.');
        }

        if (! $this->supplierAuthorization->canViewAny($user)) {
            return Response::deny('Akun memerlukan izin melihat Supplier dan akses Department Purchasing.');
        }

        if (! $user->hasDepartmentAccess('PURCHASING')) {
            return Response::deny('Department Purchasing berada di luar cakupan akses akun ini.');
        }

        if ($user->hasRole('super_admin')
            && $this->departmentAuthorization->activeDepartment($user)?->code !== 'PURCHASING') {
            return Response::deny('Super Admin harus memiliki jabatan aktif pada Department Purchasing untuk membuat Invoice Vendor.');
        }

        return Response::allow();
    }
}
