<?php

namespace App\Policies;

use App\Models\PaymentRequest;
use App\Models\User;
use App\Services\PaymentRequestAuthorization;

class PaymentRequestPolicy
{
    public function __construct(private readonly PaymentRequestAuthorization $authorization) {}

    public function viewAny(User $user): bool
    {
        return $this->authorization->canViewAny($user);
    }

    public function view(User $user, PaymentRequest $paymentRequest): bool
    {
        return $this->authorization->canView($user, $paymentRequest);
    }

    public function create(User $user): bool
    {
        return $this->authorization->canCreate($user);
    }

    public function update(User $user, PaymentRequest $paymentRequest): bool
    {
        return false;
    }

    public function delete(User $user, PaymentRequest $paymentRequest): bool
    {
        return false;
    }
}
