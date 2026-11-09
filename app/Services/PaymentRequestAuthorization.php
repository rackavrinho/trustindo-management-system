<?php

namespace App\Services;

use App\Models\PaymentRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class PaymentRequestAuthorization
{
    public function __construct(private readonly PurchaseRequestAuthorization $departmentAuthorization) {}

    public function canViewAny(User $user): bool
    {
        return $user->is_active && $user->hasPermission('payment_requests.view');
    }

    public function canCreate(User $user): bool
    {
        return $user->is_active
            && $user->hasPermission('payment_requests.create')
            && $this->departmentAuthorization->activeDepartment($user) !== null;
    }

    public function canView(User $user, PaymentRequest $paymentRequest): bool
    {
        return $this->canViewAny($user)
            && $paymentRequest->requester_id === $user->getKey();
    }

    /** @return Builder<PaymentRequest> */
    public function visibleQuery(User $user): Builder
    {
        return PaymentRequest::query()
            ->where('requester_id', $user->getKey())
            ->when(! $this->canViewAny($user), fn (Builder $query) => $query->whereRaw('1 = 0'));
    }
}
