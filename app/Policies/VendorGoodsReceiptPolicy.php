<?php

namespace App\Policies;

use App\Models\Department;
use App\Models\User;
use App\Models\VendorGoodsReceipt;
use App\Models\VendorPurchaseOrder;
use App\Services\VendorGoodsReceiptAuthorization;

class VendorGoodsReceiptPolicy
{
    public function __construct(private readonly VendorGoodsReceiptAuthorization $authorization) {}

    public function viewAny(User $user): bool
    {
        return $this->authorization->canViewAny($user);
    }

    public function view(User $user, VendorGoodsReceipt $receipt): bool
    {
        return $this->authorization->canView($user, $receipt);
    }

    public function create(User $user): bool
    {
        return $this->authorization->canCreate($user);
    }

    public function assignDepartment(User $user): bool
    {
        return $this->authorization->canCreate($user) && $this->authorization->canAssignDepartment($user);
    }

    public function createForPurchaseOrder(User $user, VendorPurchaseOrder $purchaseOrder, Department $department): bool
    {
        return $this->authorization->canCreateForPurchaseOrder($user, $purchaseOrder, $department);
    }
}
