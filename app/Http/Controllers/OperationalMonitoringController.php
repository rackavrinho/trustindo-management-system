<?php

namespace App\Http\Controllers;

use App\Models\OperationalSchedule;
use App\Models\User;
use App\Services\OperationalMonitoringService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class OperationalMonitoringController extends Controller
{
    public function index(Request $request, OperationalMonitoringService $service): Response
    {
        Gate::authorize('viewAnyOperationalMonitoring');
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'unit_id' => ['nullable', 'integer', Rule::exists('fleet_units', 'id')],
        ]);
        $data = $service->dashboard($actor, [
            'search' => trim((string) ($filters['search'] ?? '')),
            'unit_id' => isset($filters['unit_id']) ? (int) $filters['unit_id'] : null,
        ]);

        $schedules = $data['schedules']->paginate(10)->withQueryString()->through(function (OperationalSchedule $schedule): array {
            return [
                'id' => $schedule->id,
                'schedule_reference' => $schedule->schedule_reference,
                'scheduled_at' => CarbonImmutable::parse((string) $schedule->getRawOriginal('scheduled_at'))->utc()->format('Y-m-d\TH:i:s.v\Z'),
                'unit_code' => $schedule->fleetUnit->unit_code,
                'unit_name' => $schedule->fleetUnit->unit_name,
                'customer_name' => $schedule->customer->name,
                'driver_name' => $schedule->driver_name,
                'route_description' => $schedule->route_description,
                'status' => 'draft',
                'attended_at' => null,
                'departed_at' => null,
                'arrived_at' => null,
                'completed_at' => null,
            ];
        });

        return Inertia::render('operational/monitoring/index', [
            'metrics' => [
                'total_units' => $data['total_units'],
                'moving' => $data['moving'],
                'stopped' => $data['stopped'],
                'completed_jobs' => $data['completed_jobs'],
            ],
            'units' => $data['units'],
            'schedules' => $schedules,
            'filters' => [
                'search' => trim((string) ($filters['search'] ?? '')),
                'unit_id' => isset($filters['unit_id']) ? (string) $filters['unit_id'] : '',
            ],
            'cartrack' => [
                'connected' => false,
                'message' => 'Integrasi Cartrack belum terhubung.',
            ],
        ]);
    }
}
