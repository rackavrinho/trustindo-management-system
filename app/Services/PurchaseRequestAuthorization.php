<?php

namespace App\Services;

use App\Models\Department;
use App\Models\PurchaseRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class PurchaseRequestAuthorization
{
    public function canViewAny(User $user): bool
    {
        return $user->is_active && $user->hasPermission('purchase_requests.view');
    }

    public function canCreate(User $user): bool
    {
        return $user->is_active
            && $user->hasPermission('purchase_requests.create')
            && $this->activeDepartment($user) !== null;
    }

    public function canView(User $user, PurchaseRequest $purchaseRequest): bool
    {
        return $this->canViewAny($user)
            && $purchaseRequest->requester_id === $user->getKey();
    }

    /** @return Builder<PurchaseRequest> */
    public function visibleQuery(User $user): Builder
    {
        return PurchaseRequest::query()
            ->where('requester_id', $user->getKey())
            ->when(! $this->canViewAny($user), fn (Builder $query) => $query->whereRaw('1 = 0'));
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
}
