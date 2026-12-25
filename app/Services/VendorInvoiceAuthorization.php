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
        if (! $this->hasAccess($user, 'vendor_invoices.create')) {
            return false;
        }

        return ! $user->hasRole('super_admin')
            || $this->departmentAuthorization->activeDepartment($user)?->code === 'ACC';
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

    public function canReferenceForPaymentRequest(User $user, VendorInvoice $invoice): bool
    {
        if ($this->canView($user, $invoice)) {
            return true;
        }

        return $user->is_active
            && $user->hasPermission('vendor_invoices.payment_request_reference')
            && ($user->hasRole('super_admin') || $user->hasDepartmentAccess('ACC'))
            && $invoice->status === 'draft'
            && $invoice->department_code_snapshot === 'PURCHASING';
    }

    /** @return Builder<VendorInvoice> */
    public function paymentRequestSelectableQuery(User $user): Builder
    {
        return $this->paymentRequestReferenceQuery($user)
            ->whereDoesntHave('paymentRequests');
    }

    /** @return Builder<VendorInvoice> */
    public function paymentRequestReferenceQuery(User $user): Builder
    {
        if (! $user->is_active || ! $user->hasPermission('payment_requests.create')) {
            return VendorInvoice::query()->whereRaw('1 = 0');
        }

        $query = VendorInvoice::query()->where('status', 'draft');
        if ($user->hasRole('super_admin')) {
            return $query->where(function (Builder $q) use ($user): void {
                $q->where('requester_id', $user->getKey());
                if ($user->hasPermission('vendor_invoices.payment_request_reference')) {
                    $q->orWhere('department_code_snapshot', 'PURCHASING');
                }
            });
        }

        if (! $user->hasRole('admin') && $this->departmentAuthorization->activeDepartment($user)?->code !== 'ACC') {
            return $query->whereRaw('1 = 0');
        }
        if ($user->hasRole('admin') && ! $user->hasDepartmentAccess('ACC')) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($user): void {
            $q->where('requester_id', $user->getKey());
            if ($user->hasPermission('vendor_invoices.payment_request_reference')) {
                $q->orWhere('department_code_snapshot', 'PURCHASING');
            }
        });
    }

    private function hasAccess(User $user, string $permission): bool
    {
        if (! $user->is_active || ! $user->hasPermission($permission)) {
            return false;
        }

        return $user->hasRole('super_admin')
            || $user->hasDepartmentAccess('ACC');
    }
}
