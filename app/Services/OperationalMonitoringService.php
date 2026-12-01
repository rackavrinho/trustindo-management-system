<?php

namespace App\Services;

use App\Models\FleetUnit;
use App\Models\OperationalSchedule;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

class OperationalMonitoringService
{
    public function __construct(private readonly OperationalMonitoringAuthorization $authorization) {}

    /** @param array{search?: string, unit_id?: int|null} $filters
     * @return array{total_units: int, moving: null, stopped: null, completed_jobs: null, units: EloquentCollection<int, FleetUnit>, schedules: Builder<OperationalSchedule>}
     */
    public function dashboard(User $actor, array $filters = []): array
    {
        $unitsQuery = $this->authorization->visibleFleetUnitsQuery($actor);
        $units = (clone $unitsQuery)->select(['id', 'unit_code', 'license_plate', 'unit_name'])->orderBy('unit_code')->get();
        $search = (string) ($filters['search'] ?? '');
        $schedules = $this->authorization->visibleSchedulesQuery($actor)
            ->where('status', 'draft')
            ->with([
                'customer:id,customer_code,name',
                'fleetUnit:id,unit_code,license_plate,unit_name',
            ])
            ->when($filters['unit_id'] ?? null, fn (Builder $query, int $unitId) => $query->where('fleet_unit_id', $unitId))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $term = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
                $query->where(function (Builder $query) use ($term): void {
                    $query->whereRaw("schedule_reference ILIKE ? ESCAPE '!'", [$term])
                        ->orWhereRaw("driver_name ILIKE ? ESCAPE '!'", [$term])
                        ->orWhereRaw("route_description ILIKE ? ESCAPE '!'", [$term])
                        ->orWhereHas('customer', fn (Builder $customers) => $customers->whereRaw("name ILIKE ? ESCAPE '!'", [$term]))
                        ->orWhereHas('fleetUnit', fn (Builder $fleetUnits) => $fleetUnits
                            ->whereRaw("unit_code ILIKE ? ESCAPE '!'", [$term])
                            ->orWhereRaw("license_plate ILIKE ? ESCAPE '!'", [$term]));
                });
            })
            ->orderByDesc('scheduled_at')->orderByDesc('id');

        return [
            'total_units' => (clone $unitsQuery)->count(),
            'moving' => null,
            'stopped' => null,
            'completed_jobs' => null,
            'units' => $units,
            'schedules' => $schedules,
        ];
    }
}
