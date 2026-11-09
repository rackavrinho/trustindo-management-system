<?php

namespace App\Services;

use App\Models\User;
use App\Models\VendorInvoice;
use Illuminate\Database\Eloquent\Builder;

class VendorInvoiceAuthorization
{
    public function __construct(private readonly PurchaseRequestAuthorization $departmentAuthorization) {}

    public function canViewAny(User $user): bool
    {
        return $this->hasAccess($user, 'vendor_invoices.view');
    }

    public function canCreate(User $user): bool
    {
        return $this->hasAccess($user, 'vendor_invoices.create')
            && $this->departmentAuthorization->activeDepartment($user) !== null;
    }

    public function canView(User $user, VendorInvoice $invoice): bool
    {
        return $this->canViewAny($user) && $invoice->requester_id === $user->getKey();
    }

    /** @return Builder<VendorInvoice> */
    public function visibleQuery(User $user): Builder
    {
        return VendorInvoice::query()
            ->where('requester_id', $user->getKey())
            ->when(! $this->canViewAny($user), fn (Builder $query) => $query->whereRaw('1 = 0'));
    }

    private function hasAccess(User $user, string $permission): bool
    {
        if (! $user->is_active || ! $user->hasPermission($permission)) {
            return false;
        }

        return $user->hasRole('super_admin')
            || $this->departmentAuthorization->activeDepartment($user)?->code === 'ACC';
    }
}
