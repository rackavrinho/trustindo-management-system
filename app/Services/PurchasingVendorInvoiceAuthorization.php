<?php

namespace App\Services;

use App\Models\Department;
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

        return ($user->hasPermission('purchasing.vendor_invoices.view') || $user->hasPermission('purchasing.vendor_invoices.create'))
            && $user->hasDepartmentAccess('PURCHASING');
    }

    public function hasPurchasingDepartmentAssignment(User $user): bool
    {
        $departmentId = Department::query()
            ->where('code', 'PURCHASING')
            ->where('is_active', true)
            ->value('id');

        if ($departmentId === null) {
            return false;
        }

        if ($user->position_id !== null) {
            return $user->position()
                ->where('is_active', true)
                ->where('department_id', $departmentId)
                ->whereHas('department', fn (Builder $query) => $query->where('is_active', true))
                ->exists();
        }

        return $user->hasRole('super_admin')
            && $user->departmentAccessScopes()->whereKey($departmentId)->exists();
    }

    /** @return Builder<VendorInvoice> */
    public function visibleQuery(User $user): Builder
    {
        if (! $this->canOpen($user)) {
            return VendorInvoice::query()->whereRaw('1 = 0');
        }

        if ($user->hasRole('super_admin')) {
            return $this->invoiceAuthorization->visibleQuery($user);
        }
        if ($user->hasDepartmentAccess('PURCHASING')) {
            return VendorInvoice::query()->where('requester_id', $user->getKey());
        }

        return $this->invoiceAuthorization->visibleQuery($user);
    }

    public function hasAccountingDataScope(User $user): bool
    {
        return $this->invoiceAuthorization->canViewAny($user);
    }
}
