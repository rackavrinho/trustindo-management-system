<?php

namespace App\Policies;

use App\Models\User;
use App\Models\VendorInvoice;
use App\Services\VendorInvoiceAuthorization;

class VendorInvoicePolicy
{
    public function __construct(private readonly VendorInvoiceAuthorization $authorization) {}

    public function viewAny(User $user): bool
    {
        return $this->authorization->canViewAny($user);
    }

    public function view(User $user, VendorInvoice $invoice): bool
    {
        return $this->authorization->canView($user, $invoice);
    }

    public function create(User $user): bool
    {
        return $this->authorization->canCreate($user);
    }

    public function update(User $user, VendorInvoice $invoice): bool
    {
        return false;
    }

    public function delete(User $user, VendorInvoice $invoice): bool
    {
        return false;
    }
}
