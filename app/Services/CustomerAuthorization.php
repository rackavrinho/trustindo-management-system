<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class CustomerAuthorization
{
    /**
     * Determine whether the user can access the customer list.
     */
    public function canViewAny(User $user): bool
    {
        return $this->hasGlobalAccess($user, 'customers.view');
    }

    /**
     * Determine whether the user can view the customer.
     */
    public function canView(User $user, Customer $customer): bool
    {
        return $this->hasGlobalAccess($user, 'customers.view');
    }

    /**
     * Determine whether the user can create customers.
     */
    public function canCreate(User $user): bool
    {
        return $this->hasGlobalAccess($user, 'customers.create');
    }

    /**
     * Determine whether the user can update the customer.
     */
    public function canUpdate(User $user, Customer $customer): bool
    {
        return $this->hasGlobalAccess($user, 'customers.update');
    }

    /**
     * Build the customer query visible to the user.
     *
     * @return Builder<Customer>
     */
    public function visibleQuery(User $user): Builder
    {
        return $this->hasGlobalAccess($user, 'customers.view')
            ? Customer::query()
            : Customer::query()->whereRaw('1 = 0');
    }

    private function hasGlobalAccess(User $user, string $permission): bool
    {
        if (! $user->is_active || ! $user->hasPermission($permission)) {
            return false;
        }

        if ($user->hasRole('super_admin')) {
            return true;
        }

        if (! $user->hasRole('admin') && ! $user->hasRole('user')) {
            return false;
        }

        return $this->hasActiveSalesPosition($user);
    }

    private function hasActiveSalesPosition(User $user): bool
    {
        return $user->hasDepartmentAccess('SALES');
    }
}
