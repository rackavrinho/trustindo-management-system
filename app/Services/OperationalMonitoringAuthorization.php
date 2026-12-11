<?php

namespace App\Services;

use App\Models\DeliveryNote;
use App\Models\FleetUnit;
use App\Models\OperationalSchedule;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class OperationalMonitoringAuthorization
{
    public function canViewAny(User $user): bool
    {
        if (! $user->is_active || ! $user->hasPermission('operational_monitoring.view')) {
            return false;
        }

        return $user->hasDepartmentAccess('OPS');
    }

    /** @return Builder<FleetUnit> */
    public function visibleFleetUnitsQuery(User $user): Builder
    {
        return FleetUnit::query()
            ->when(! $this->canViewAny($user), fn (Builder $query) => $query->whereRaw('1 = 0'));
    }

    /** @return Builder<OperationalSchedule> */
    public function visibleSchedulesQuery(User $user): Builder
    {
        return OperationalSchedule::query()
            ->when(! $this->canViewAny($user), fn (Builder $query) => $query->whereRaw('1 = 0'));
    }

    /** @return Builder<DeliveryNote> */
    public function visibleDeliveryNotesQuery(User $user): Builder
    {
        return DeliveryNote::query()
            ->whereNotNull('operational_schedule_id')
            ->whereHas('operationalSchedule', fn (Builder $schedules) => $schedules->whereIn('id', $this->visibleSchedulesQuery($user)->select('id')));
    }
}
