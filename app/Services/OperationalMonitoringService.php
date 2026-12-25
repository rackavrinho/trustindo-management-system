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
     * @return array{total_units: int, scheduled_units: int, unscheduled_units: int, schedule_count: int, delivery_note_count: int, units: EloquentCollection<int, FleetUnit>, schedules: Builder<OperationalSchedule>}
     */
    public function dashboard(User $actor, array $filters = []): array
    {
        $unitsQuery = $this->authorization->visibleFleetUnitsQuery($actor);
        $units = (clone $unitsQuery)->select(['id', 'unit_code', 'license_plate', 'unit_name'])->orderBy('unit_code')->get();
        $search = (string) ($filters['search'] ?? '');
        $schedules = $this->authorization->visibleSchedulesQuery($actor)
            ->with([
                'customer:id,customer_code,name',
                'fleetUnit:id,unit_code,license_plate,unit_name',
                'deliveryNotes:id,operational_schedule_id,delivery_uuid,delivery_date,driver_name,status',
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
            'scheduled_units' => (clone $schedules)->distinct('fleet_unit_id')->count('fleet_unit_id'),
            'unscheduled_units' => max(0, (clone $unitsQuery)->count() - (clone $schedules)->distinct('fleet_unit_id')->count('fleet_unit_id')),
            'schedule_count' => (clone $schedules)->count(),
            'delivery_note_count' => $this->authorization->visibleDeliveryNotesQuery($actor)->count(),
            'units' => $units,
            'schedules' => $schedules,
        ];
    }
}
