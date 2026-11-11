<?php

namespace App\Policies;

use App\Models\Supplier;
use App\Models\User;
use App\Services\SupplierAuthorization;

class SupplierPolicy
{
    public function __construct(private readonly SupplierAuthorization $authorization) {}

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
}
