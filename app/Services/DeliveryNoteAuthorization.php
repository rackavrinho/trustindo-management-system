<?php

namespace App\Services;

use App\Models\DeliveryNote;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class DeliveryNoteAuthorization
{
    public function __construct(private readonly CustomerPurchaseOrderAuthorization $purchaseOrderAuthorization) {}

    public function canViewAny(User $user): bool
    {
        return $this->hasAccess($user, 'delivery_notes.view');
    }

    public function canCreate(User $user): bool
    {
        return $this->hasAccess($user, 'delivery_notes.create');
    }

    public function canView(User $user, DeliveryNote $deliveryNote): bool
    {
        return $this->canViewAny($user)
            && ($user->hasRole('super_admin') || $deliveryNote->created_by === $user->getKey())
            && $this->purchaseOrderAuthorization->canView($user, $deliveryNote->purchaseOrder);
    }

    /** @return Builder<DeliveryNote> */
    public function visibleQuery(User $user): Builder
    {
        $query = DeliveryNote::query();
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
