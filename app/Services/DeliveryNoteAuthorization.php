<?php

namespace App\Services;

use App\Models\DeliveryNote;
use App\Models\OperationalSchedule;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class DeliveryNoteAuthorization
{
    public function __construct(
        private readonly CustomerPurchaseOrderAuthorization $purchaseOrderAuthorization,
        private readonly OperationalScheduleAuthorization $operationalScheduleAuthorization,
    ) {}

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
        if ($deliveryNote->operational_schedule_id !== null) {
            return false;
        }

        return $this->canViewAny($user)
            && ($user->hasRole('super_admin') || $deliveryNote->created_by === $user->getKey())
            && $this->purchaseOrderAuthorization->canView($user, $deliveryNote->purchaseOrder);
    }

    public function canViewOperational(User $user, DeliveryNote $deliveryNote): bool
    {
        $schedule = $deliveryNote->operationalSchedule;

        return $deliveryNote->operational_schedule_id !== null
            && $schedule instanceof OperationalSchedule
            && $this->operationalScheduleAuthorization->canViewOperationalDeliveryNotes($user)
            && $this->operationalScheduleAuthorization->canView($user, $schedule);
    }

    public function canViewOperationalAny(User $user): bool
    {
        return $this->operationalScheduleAuthorization->canViewOperationalDeliveryNotes($user);
    }

    public function canCreateOperational(User $user): bool
    {
        return $this->operationalScheduleAuthorization->canCreateOperationalDeliveryNotes($user);
    }

    /** @return Builder<OperationalSchedule> */
    public function visibleSchedulesForOperational(User $user): Builder
    {
        if (! $this->canCreateOperational($user)) {
            return OperationalSchedule::query()->whereRaw('1 = 0');
        }

        return $this->operationalScheduleAuthorization->visibleQuery($user);
    }

    /** @return Builder<DeliveryNote> */
    public function deliveryNotesForSchedule(User $user, OperationalSchedule $schedule): Builder
    {
        if (! $this->operationalScheduleAuthorization->canViewOperationalDeliveryNotes($user)
            || ! $this->operationalScheduleAuthorization->canView($user, $schedule)) {
            return DeliveryNote::query()->whereRaw('1 = 0');
        }

        return DeliveryNote::query()->where('operational_schedule_id', $schedule->getKey());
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
