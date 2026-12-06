<?php

namespace App\Services;

use App\Models\Supplier;
use App\Models\User;
use App\Models\VendorQuotation;
use Illuminate\Database\Eloquent\Builder;

class VendorQuotationAuthorization
{
    public function __construct(
        private readonly PurchaseRequestAuthorization $departmentAuthorization,
        private readonly SupplierAuthorization $supplierAuthorization,
    ) {}

    public function canViewAny(User $user): bool
    {
        return $this->hasAccess($user, 'vendor_quotations.view');
    }

    public function canCreate(User $user): bool
    {
        return $this->hasAccess($user, 'vendor_quotations.create')
            && $this->departmentAuthorization->activeDepartment($user) !== null
            && $this->supplierAuthorization->canViewAny($user);
    }

    public function canCreateForSupplier(User $user, Supplier $supplier): bool
    {
        return $this->canCreate($user) && $this->supplierAuthorization->canView($user, $supplier);
    }

    public function canView(User $user, VendorQuotation $quotation): bool
    {
        return $this->canViewAny($user)
            && ($user->hasRole('super_admin') || $quotation->created_by === $user->getKey());
    }

    /** @return Builder<VendorQuotation> */
    public function visibleQuery(User $user): Builder
    {
        $query = VendorQuotation::query();
        if (! $this->canViewAny($user)) {
            return $query->whereRaw('1 = 0');
        }

        return $user->hasRole('super_admin') ? $query : $query->where('created_by', $user->getKey());
    }

    /** @return Builder<Supplier> */
    public function selectableSuppliers(User $user): Builder
    {
        return $this->supplierAuthorization->visibleQuery($user);
    }

    private function hasAccess(User $user, string $permission): bool
    {
        if (! $user->is_active || ! $user->hasPermission($permission)) {
            return false;
        }

        return $user->hasRole('super_admin')
            || $this->departmentAuthorization->activeDepartment($user)?->code === 'PURCHASING';
    }
}
