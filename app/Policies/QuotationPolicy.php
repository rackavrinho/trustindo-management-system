<?php

namespace App\Policies;

use App\Models\Quotation;
use App\Models\User;
use App\Services\BusinessDraftDataLifecycle;
use App\Services\QuotationAuthorization;

class QuotationPolicy
{
    public function __construct(
        private readonly QuotationAuthorization $authorization,
        private readonly BusinessDraftDataLifecycle $lifecycle,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->authorization->canViewAny($user);
    }

    public function view(User $user, Quotation $quotation): bool
    {
        return $this->authorization->canView($user, $quotation);
    }

    public function create(User $user): bool
    {
        return $this->authorization->canCreate($user);
    }

    public function release(User $user, Quotation $quotation): bool
    {
        return $this->authorization->canRelease($user, $quotation);
    }

    public function update(User $user, Quotation $quotation): bool
    {
        return false;
    }

    public function delete(User $user, Quotation $quotation): bool
    {
        return $this->lifecycle->canDelete($user, $quotation);
    }

    public function restore(User $user, Quotation $quotation): bool
    {
        return $this->lifecycle->canRestore($user, $quotation);
    }

    public function assignHistoricalDepartment(User $user, Quotation $quotation): bool
    {
        return $this->authorization->canAssignHistoricalDepartment($user, $quotation);
    }
}
