<?php

namespace App\Services;

use App\Models\Quotation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class QuotationAuthorization
{
    public function canViewAny(User $user): bool
    {
        return $this->hasPermissionAndRole($user, 'quotations.view');
    }

    public function canCreate(User $user): bool
    {
        return $this->hasPermissionAndRole($user, 'quotations.create');
    }

    public function canRelease(User $user, Quotation $quotation): bool
    {
        return $this->canView($user, $quotation)
            && $this->hasPermissionAndRole($user, 'quotations.release');
    }

    public function canView(User $user, Quotation $quotation): bool
    {
        return $this->canViewAny($user) && ($user->hasRole('super_admin') || $quotation->created_by === $user->getKey());
    }

    /** @return Builder<Quotation> */
    public function visibleQuery(User $user): Builder
    {
        $query = Quotation::query();
        if (! $this->canViewAny($user)) {
            return $query->whereRaw('1 = 0');
        }

        return $user->hasRole('super_admin') ? $query : $query->where('created_by', $user->getKey());
    }

    private function hasPermissionAndRole(User $user, string $permission): bool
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
