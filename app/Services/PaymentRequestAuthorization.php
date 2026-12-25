<?php

namespace App\Services;

use App\Models\Department;
use App\Models\PaymentRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class PaymentRequestAuthorization
{
    public function __construct(
        private readonly PurchaseRequestAuthorization $departmentAuthorization,
        private readonly PurchasingDepartmentResolver $departmentResolver,
    ) {}

    public function canViewAny(User $user): bool
    {
        return $user->is_active && $user->hasPermission('payment_requests.view');
    }

    public function canCreate(User $user): bool
    {
        if (! $user->is_active || ! $user->hasPermission('payment_requests.create')) {
            return false;
        }

        if (! $user->hasRole('admin') && $this->departmentAuthorization->activeDepartment($user) !== null) {
            return $this->departmentAuthorization->activeDepartment($user)->code === 'ACC';
        }

        return $this->departmentResolver->canCreateInPurchasing(
            $user,
            'payment_requests.create',
            'payment_requests.assign_department',
            'ACC',
        );
    }

    public function requiresExplicitDepartment(User $user): bool
    {
        return $this->departmentResolver->requiresExplicitDepartment(
            $user,
            'payment_requests.create',
            'payment_requests.assign_department',
            'ACC',
        );
    }

    /** @return Collection<int, Department> */
    public function selectableDepartments(User $user): Collection
    {
        return $this->departmentResolver->selectableDepartments(
            $user,
            'payment_requests.create',
            'payment_requests.assign_department',
            'ACC',
        );
    }

    public function resolveDepartment(User $user, ?int $departmentId): Department
    {
        return $this->departmentResolver->resolve(
            $user,
            $departmentId,
            'payment_requests.create',
            'payment_requests.assign_department',
            'ACC',
        );
    }

    public function canView(User $user, PaymentRequest $paymentRequest): bool
    {
        return $this->canViewAny($user)
            && $paymentRequest->requester_id === $user->getKey();
    }

    /** @return Builder<PaymentRequest> */
    public function visibleQuery(User $user): Builder
    {
        $query = PaymentRequest::query()
            ->where('requester_id', $user->getKey())
            ->when(! $this->canViewAny($user), fn (Builder $query) => $query->whereRaw('1 = 0'));

        if ($user->hasRole('admin')) {
            $query->whereIn('department_id', $user->departmentAccessIds() ?: [-1]);
        }

        return $query;
    }
}
