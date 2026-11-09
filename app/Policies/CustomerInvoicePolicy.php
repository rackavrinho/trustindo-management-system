<?php

namespace App\Policies;

use App\Models\CustomerInvoice;
use App\Models\User;
use App\Services\CustomerInvoiceAuthorization;

class CustomerInvoicePolicy
{
    public function __construct(private readonly CustomerInvoiceAuthorization $authorization) {}

    public function viewAny(User $user): bool
    {
        return $this->authorization->canViewAny($user);
    }

    public function viewAnyForAccounting(User $user): bool
    {
        return $this->authorization->canViewAnyForAccounting($user);
    }

    public function viewForAccounting(User $user, CustomerInvoice $invoice): bool
    {
        return $this->authorization->canViewForAccounting($user, $invoice);
    }

    public function view(User $user, CustomerInvoice $invoice): bool
    {
        return $this->authorization->canView($user, $invoice);
    }

    public function create(User $user): bool
    {
        return $this->authorization->canCreate($user);
    }

    public function update(User $user, CustomerInvoice $invoice): bool
    {
        return false;
    }

    public function delete(User $user, CustomerInvoice $invoice): bool
    {
        return false;
    }
}
