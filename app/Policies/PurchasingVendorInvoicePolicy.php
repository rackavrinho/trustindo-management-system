<?php

namespace App\Policies;

use App\Models\User;
use App\Models\VendorInvoice;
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

        if (! $user->hasModuleAccess('purchasing')) {
            return Response::deny('Module Access Purchasing belum aktif untuk akun ini.');
        }

        if ($user->hasRole('super_admin')) {
            if (! $this->purchasingAuthorization->hasPurchasingDepartmentAssignment($user)) {
                return Response::deny('Super Admin memerlukan penempatan pada departemen Purchasing untuk membuat Invoice Vendor. Hubungi pengelola akun untuk memperbarui departemen.');
            }
        } elseif (! $user->hasDepartmentAccess('PURCHASING')) {
            return Response::deny('Department Purchasing berada di luar cakupan akses akun ini.');
        }

        if (! $this->supplierAuthorization->canViewAny($user)) {
            return Response::deny('Akun memerlukan izin melihat Supplier dan akses Department Purchasing.');
        }

        return Response::allow();
    }
}
