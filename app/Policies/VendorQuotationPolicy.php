<?php

namespace App\Policies;

use App\Models\Supplier;
use App\Models\User;
use App\Models\VendorQuotation;
use App\Services\BusinessDraftDataLifecycle;
use App\Services\VendorQuotationAuthorization;

class VendorQuotationPolicy
{
    public function __construct(
        private readonly VendorQuotationAuthorization $authorization,
        private readonly BusinessDraftDataLifecycle $lifecycle,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->authorization->canViewAny($user);
    }

    public function view(User $user, VendorQuotation $quotation): bool
    {
        return $this->authorization->canView($user, $quotation);
    }

    public function create(User $user): bool
    {
        return $this->authorization->canCreate($user);
    }

    public function createForSupplier(User $user, Supplier $supplier): bool
    {
        return $this->authorization->canCreateForSupplier($user, $supplier);
    }

    public function delete(User $user, VendorQuotation $quotation): bool
    {
        return $this->lifecycle->canDelete($user, $quotation);
    }

    public function restore(User $user, VendorQuotation $quotation): bool
    {
        return $this->lifecycle->canRestore($user, $quotation);
    }
}
