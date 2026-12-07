<?php

namespace App\Policies;

use App\Models\Supplier;
use App\Models\User;
use App\Models\VendorPurchaseOrder;
use App\Services\BusinessDraftDataLifecycle;
use App\Services\VendorPurchaseOrderAuthorization;

class VendorPurchaseOrderPolicy
{
    public function __construct(
        private readonly VendorPurchaseOrderAuthorization $authorization,
        private readonly BusinessDraftDataLifecycle $lifecycle,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->authorization->canViewAny($user);
    }

    public function view(User $user, VendorPurchaseOrder $purchaseOrder): bool
    {
        return $this->authorization->canView($user, $purchaseOrder);
    }

    public function release(User $user, VendorPurchaseOrder $purchaseOrder): bool
    {
        return $this->authorization->canRelease($user, $purchaseOrder);
    }

    public function create(User $user): bool
    {
        return $this->authorization->canCreate($user);
    }

    public function assignDepartment(User $user): bool
    {
        return $this->authorization->canCreate($user) && $this->authorization->canAssignDepartment($user);
    }

    public function createForSupplier(User $user, Supplier $supplier): bool
    {
        return $this->authorization->canCreateForSupplier($user, $supplier);
    }

    public function delete(User $user, VendorPurchaseOrder $purchaseOrder): bool
    {
        return $this->lifecycle->canDelete($user, $purchaseOrder);
    }

    public function restore(User $user, VendorPurchaseOrder $purchaseOrder): bool
    {
        return $this->lifecycle->canRestore($user, $purchaseOrder);
    }
}
