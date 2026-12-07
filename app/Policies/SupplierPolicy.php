<?php

namespace App\Policies;

use App\Models\Supplier;
use App\Models\User;
use App\Services\BusinessDraftDataLifecycle;
use App\Services\SupplierAuthorization;

class SupplierPolicy
{
    public function __construct(
        private readonly SupplierAuthorization $authorization,
        private readonly BusinessDraftDataLifecycle $lifecycle,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->authorization->canViewAny($user);
    }

    public function view(User $user, Supplier $supplier): bool
    {
        return $this->authorization->canView($user, $supplier);
    }

    public function create(User $user): bool
    {
        return $this->authorization->canCreate($user);
    }

    public function delete(User $user, Supplier $supplier): bool
    {
        return $this->lifecycle->canDelete($user, $supplier);
    }

    public function restore(User $user, Supplier $supplier): bool
    {
        return $this->lifecycle->canRestore($user, $supplier);
    }
}
