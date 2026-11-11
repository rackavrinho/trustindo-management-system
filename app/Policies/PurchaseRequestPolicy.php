<?php

namespace App\Policies;

use App\Models\PurchaseRequest;
use App\Models\User;
use App\Services\PurchaseRequestAuthorization;

class PurchaseRequestPolicy
{
    public function __construct(private readonly PurchaseRequestAuthorization $authorization) {}

    public function viewAny(User $user): bool
    {
        return $this->authorization->canViewAny($user);
    }

    public function viewApprovedAny(User $user): bool
    {
        return $this->authorization->canViewApprovedAny($user);
    }

    public function view(User $user, PurchaseRequest $purchaseRequest): bool
    {
        return $this->authorization->canView($user, $purchaseRequest);
    }

    public function create(User $user): bool
    {
        return $this->authorization->canCreate($user);
    }

    public function update(User $user, PurchaseRequest $purchaseRequest): bool
    {
        return false;
    }

    public function delete(User $user, PurchaseRequest $purchaseRequest): bool
    {
        return false;
    }
}
