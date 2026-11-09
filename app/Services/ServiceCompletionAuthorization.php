<?php

namespace App\Services;

use App\Models\ServiceCompletionRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class ServiceCompletionAuthorization
{
    public function __construct(private readonly CustomerPurchaseOrderAuthorization $purchaseOrderAuthorization) {}

    public function canViewAny(User $user): bool
    {
        return $this->hasAccess($user, 'service_completions.view');
    }

    public function canCreate(User $user): bool
    {
        return $this->hasAccess($user, 'service_completions.create');
    }

    public function canView(User $user, ServiceCompletionRecord $record): bool
    {
        return $this->canViewAny($user)
            && ($user->hasRole('super_admin') || $record->created_by === $user->getKey())
            && $this->purchaseOrderAuthorization->canView($user, $record->purchaseOrder);
    }

    /** @return Builder<ServiceCompletionRecord> */
    public function visibleQuery(User $user): Builder
    {
        $query = ServiceCompletionRecord::query();
        if (! $this->canViewAny($user)) {
            return $query->whereRaw('1 = 0');
        }

        if (! $user->hasRole('super_admin')) {
            $query->where('created_by', $user->getKey());
        }

        return $query->whereHas('purchaseOrder', function (Builder $purchaseOrders) use ($user): void {
            if (! $user->hasRole('super_admin')) {
                $purchaseOrders->where('received_by', $user->getKey());
            }
        });
    }

    private function hasAccess(User $user, string $permission): bool
    {
        if (! $user->is_active || ! $user->hasPermission($permission)) {
            return false;
        }

        if ($user->hasRole('super_admin')) {
            return true;
        }

        return $user->position()
            ->where('is_active', true)
            ->whereHas('department', fn (Builder $query) => $query->where('is_active', true)->where('code', 'SALES'))
            ->exists();
    }
}
