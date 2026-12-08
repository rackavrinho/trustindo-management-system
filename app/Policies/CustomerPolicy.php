<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;
use App\Services\BusinessDraftDataLifecycle;
use App\Services\CustomerAuthorization;

class CustomerPolicy
{
    public function __construct(
        private readonly CustomerAuthorization $authorization,
        private readonly BusinessDraftDataLifecycle $lifecycle,
    ) {
        //
    }

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $this->authorization->canViewAny($user);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Customer $customer): bool
    {
        return $this->authorization->canView($user, $customer);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $this->authorization->canCreate($user);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Customer $customer): bool
    {
        return $this->authorization->canUpdate($user, $customer);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Customer $customer): bool
    {
        return $this->lifecycle->canDelete($user, $customer);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Customer $customer): bool
    {
        return $this->lifecycle->canRestore($user, $customer);
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Customer $customer): bool
    {
        return false;
    }
}
