<?php

namespace App\Policies;

use App\Models\CustomerPurchaseOrder;
use App\Models\User;
use App\Services\CustomerPurchaseOrderAuthorization;

class CustomerPurchaseOrderPolicy
{
    public function __construct(private readonly CustomerPurchaseOrderAuthorization $authorization) {}

    public function viewAny(User $user): bool
    {
        return $this->authorization->canViewAny($user);
    }

    public function view(User $user, CustomerPurchaseOrder $purchaseOrder): bool
    {
        return $this->authorization->canView($user, $purchaseOrder);
    }

    public function create(User $user): bool
    {
        return $this->authorization->canCreate($user);
    }

    public function update(User $user, CustomerPurchaseOrder $purchaseOrder): bool
    {
        return false;
    }

    public function delete(User $user, CustomerPurchaseOrder $purchaseOrder): bool
    {
        return false;
    }
}
