<?php

namespace App\Policies;

use App\Models\PurchaseRequest;
use App\Models\User;
use App\Services\BusinessDraftDataLifecycle;
use App\Services\PurchaseRequestAuthorization;

class PurchaseRequestPolicy
{
    public function __construct(
        private readonly PurchaseRequestAuthorization $authorization,
        private readonly BusinessDraftDataLifecycle $lifecycle,
    ) {}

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

    public function submit(User $user, PurchaseRequest $purchaseRequest): bool
    {
        return $this->authorization->canSubmit($user, $purchaseRequest);
    }

    public function reviewAny(User $user): bool
    {
        return $this->authorization->canReviewAny($user);
    }

    public function review(User $user, PurchaseRequest $purchaseRequest): bool
    {
        return $this->authorization->canReview($user, $purchaseRequest);
    }

    public function approve(User $user, PurchaseRequest $purchaseRequest): bool
    {
        return $this->authorization->canApprove($user, $purchaseRequest);
    }

    public function reject(User $user, PurchaseRequest $purchaseRequest): bool
    {
        return $this->authorization->canReject($user, $purchaseRequest);
    }

    public function update(User $user, PurchaseRequest $purchaseRequest): bool
    {
        return false;
    }

    public function delete(User $user, PurchaseRequest $purchaseRequest): bool
    {
        return $this->lifecycle->canDelete($user, $purchaseRequest);
    }

    public function restore(User $user, PurchaseRequest $purchaseRequest): bool
    {
        return $this->lifecycle->canRestore($user, $purchaseRequest);
    }
}
