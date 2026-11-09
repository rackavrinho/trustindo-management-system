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
        return $this->hasGlobalAccess($user, 'customers.view') ||
            $this->isAssignedPicViewer($user);
    }

    /**
     * Determine whether the user can view the customer.
     */
    public function canView(User $user, Customer $customer): bool
    {
        if ($this->hasGlobalAccess($user, 'customers.view')) {
            return true;
        }

        return $this->isAssignedPicViewer($user) &&
            $customer->responsible_user_id === $user->getKey();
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
        $query = Customer::query();

        if ($this->hasGlobalAccess($user, 'customers.view')) {
            return $query;
        }

        if ($this->isAssignedPicViewer($user)) {
            return $query->where('responsible_user_id', $user->getKey());
        }

        return $query->whereRaw('1 = 0');
    }

    private function hasGlobalAccess(User $user, string $permission): bool
    {
        if (! $user->is_active || ! $user->hasPermission($permission)) {
            return false;
        }

        if ($user->hasRole('super_admin')) {
            return true;
        }

        return $this->hasActiveSalesPosition($user);
    }

    private function isAssignedPicViewer(User $user): bool
    {
        if (! $user->is_active ||
            ! $user->hasRole('pic') ||
            ! $user->hasPermission('customers.view')) {
            return false;
        }

        return $user->position()
            ->where('is_active', true)
            ->whereHas('department', function (Builder $query): void {
                $query->where('is_active', true)
                    ->where('code', '!=', 'SALES');
            })
            ->exists();
    }

    private function hasActiveSalesPosition(User $user): bool
    {
        return $user->position()
            ->where('is_active', true)
            ->whereHas('department', function (Builder $query): void {
                $query->where('is_active', true)
                    ->where('code', 'SALES');
            })
            ->exists();
    }
}
