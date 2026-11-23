<?php

namespace App\Policies;

use App\Models\CustomerPurchaseOrder;
use App\Models\User;
use App\Services\CustomerPurchaseOrderAuthorization;
use App\Services\CustomerPurchaseOrderReferenceAuthorization;

class CustomerPurchaseOrderPolicy
{
    public function __construct(
        private readonly CustomerPurchaseOrderAuthorization $authorization,
        private readonly CustomerPurchaseOrderReferenceAuthorization $referenceAuthorization,
    ) {}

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

    public function referenceForPurchaseRequest(User $user, CustomerPurchaseOrder $purchaseOrder): bool
    {
        return $this->referenceAuthorization->canReferenceForPurchaseRequest($user);
    }

    public function referenceForVendorPurchaseOrder(User $user, CustomerPurchaseOrder $purchaseOrder): bool
    {
        return $this->referenceAuthorization->canReferenceForVendorPurchaseOrder($user);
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
