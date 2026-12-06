<?php

namespace App\Services;

use App\Models\Department;
use App\Models\PurchaseRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class PurchaseRequestAuthorization
{
    public function canViewAny(User $user): bool
    {
        return $user->is_active && $user->hasPermission('purchase_requests.view');
    }

    public function canViewApprovedAny(User $user): bool
    {
        if (! $user->is_active || ! $user->hasPermission('purchasing.approved_purchase_requests.view')) {
            return false;
        }

        return $user->hasRole('super_admin')
            || $this->activeDepartment($user)?->code === 'PURCHASING';
    }

    public function canCreate(User $user): bool
    {
        return $user->is_active
            && $user->hasPermission('purchase_requests.create')
            && ($this->activeDepartment($user) !== null || $this->departmentResolver()->canCreateInPurchasing(
                $user,
                'purchase_requests.create',
                'purchase_requests.assign_department',
                'ACC',
            ));
    }

    public function requiresExplicitDepartment(User $user): bool
    {
        return $this->departmentResolver()->requiresExplicitDepartment(
            $user,
            'purchase_requests.create',
            'purchase_requests.assign_department',
            'ACC',
        );
    }

    /** @return Collection<int, Department> */
    public function selectableDepartments(User $user): Collection
    {
        return $this->departmentResolver()->selectableDepartments(
            $user,
            'purchase_requests.create',
            'purchase_requests.assign_department',
            'ACC',
        );
    }

    public function resolveDepartment(User $user, ?int $departmentId): Department
    {
        return $this->departmentResolver()->resolve(
            $user,
            $departmentId,
            'purchase_requests.create',
            'purchase_requests.assign_department',
            'ACC',
            true,
        );
    }

    public function canView(User $user, PurchaseRequest $purchaseRequest): bool
    {
        return $this->canViewAny($user)
            && $purchaseRequest->requester_id === $user->getKey();
    }

    public function canSubmit(User $user, PurchaseRequest $purchaseRequest): bool
    {
        return $user->is_active
            && $user->hasPermission('purchase_requests.submit')
            && $purchaseRequest->requester_id === $user->getKey()
            && Department::query()
                ->whereKey($purchaseRequest->department_id)
                ->where('code', 'ACC')
                ->where('is_active', true)
                ->exists()
            && in_array($purchaseRequest->status, ['draft', 'submitted'], true);
    }

    public function canReviewAny(User $user): bool
    {
        $department = $this->activeDepartment($user);

        return $user->is_active
            && $user->hasPermission('purchase_requests.review')
            && $department instanceof Department
            && $department->is_active
            && $department->code === 'ACC';
    }

    public function canReview(User $user, PurchaseRequest $purchaseRequest): bool
    {
        $department = $this->activeDepartment($user);

        return $this->canReviewAny($user)
            && $purchaseRequest->status === 'submitted'
            && $purchaseRequest->requester_id !== $user->getKey()
            && $department?->getKey() === $purchaseRequest->department_id;
    }

    public function canApprove(User $user, PurchaseRequest $purchaseRequest): bool
    {
        return $this->canActOnReview($user, $purchaseRequest, ['submitted', 'approved'])
            && $user->hasPermission('purchase_requests.approve');
    }

    public function canReject(User $user, PurchaseRequest $purchaseRequest): bool
    {
        return $this->canActOnReview($user, $purchaseRequest, ['submitted', 'rejected'])
            && $user->hasPermission('purchase_requests.reject');
    }

    /** @param list<string> $statuses */
    private function canActOnReview(User $user, PurchaseRequest $purchaseRequest, array $statuses): bool
    {
        $department = $this->activeDepartment($user);

        return $this->canReviewAny($user)
            && in_array($purchaseRequest->status, $statuses, true)
            && $purchaseRequest->requester_id !== $user->getKey()
            && $department?->getKey() === $purchaseRequest->department_id;
    }

    /** @return Builder<PurchaseRequest> */
    public function reviewQuery(User $user): Builder
    {
        $department = $this->activeDepartment($user);

        return PurchaseRequest::query()
            ->where('status', 'submitted')
            ->where('department_id', $department?->getKey() ?? 0)
            ->where('requester_id', '<>', $user->getKey())
            ->when(! $this->canReviewAny($user), fn (Builder $query) => $query->whereRaw('1 = 0'));
    }

    /** @return Builder<PurchaseRequest> */
    public function visibleQuery(User $user): Builder
    {
        return PurchaseRequest::query()
            ->where('requester_id', $user->getKey())
            ->when(! $this->canViewAny($user), fn (Builder $query) => $query->whereRaw('1 = 0'));
    }

    /**
     * @return Builder<PurchaseRequest>
     */
    public function approvedVisibleQuery(User $user): Builder
    {
        return PurchaseRequest::query()
            ->where('status', 'approved')
            ->whereNotNull('submitted_at')
            ->whereNotNull('submitted_by')
            ->whereNotNull('approved_at')
            ->whereNotNull('approved_by')
            ->whereColumn('submitted_by', '=', 'requester_id')
            ->whereColumn('approved_by', '<>', 'requester_id')
            ->when(! $this->canViewApprovedAny($user), fn (Builder $query) => $query->whereRaw('1 = 0'));
    }

    public function activeDepartment(User $user): ?Department
    {
        if (! $user->is_active) {
            return null;
        }

        $position = $user->position()
            ->where('is_active', true)
            ->whereHas('department', fn (Builder $query) => $query->where('is_active', true))
            ->with('department')
            ->first();

        return $position?->department;
    }

    private function departmentResolver(): PurchasingDepartmentResolver
    {
        return new PurchasingDepartmentResolver($this);
    }
}
