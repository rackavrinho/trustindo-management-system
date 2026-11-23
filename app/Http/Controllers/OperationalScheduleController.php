<?php

namespace App\Http\Controllers;

use App\Http\Requests\OperationalSchedules\StoreOperationalScheduleRequest;
use App\Models\OperationalSchedule;
use App\Models\User;
use App\Services\FleetUnitAuthorization;
use App\Services\OperationalScheduleAuthorization;
use App\Services\OperationalScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class OperationalScheduleController extends Controller
{
    public function index(Request $request, OperationalScheduleAuthorization $authorization): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        Gate::authorize('viewAny', OperationalSchedule::class);

        $validated = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $search = trim((string) ($validated['search'] ?? ''));
        $schedules = $authorization->visibleQuery($actor)
            ->with([
                'customer:id,customer_code,name',
                'fleetUnit:id,unit_code,license_plate,unit_name',
            ])
            ->when($search !== '', function ($query) use ($search): void {
                $term = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
                $query->where(function ($query) use ($term): void {
                    $query->whereRaw("schedule_reference ILIKE ? ESCAPE '!'", [$term])
                        ->orWhereRaw("driver_name ILIKE ? ESCAPE '!'", [$term])
                        ->orWhereRaw("route_description ILIKE ? ESCAPE '!'", [$term])
                        ->orWhereHas('customer', fn ($customers) => $customers->whereRaw("name ILIKE ? ESCAPE '!'", [$term]))
                        ->orWhereHas('fleetUnit', fn ($units) => $units
                            ->whereRaw("unit_code ILIKE ? ESCAPE '!'", [$term])
                            ->orWhereRaw("license_plate ILIKE ? ESCAPE '!'", [$term]));
                });
            })
            ->orderByDesc('scheduled_at')->orderByDesc('id')->paginate(10)->withQueryString();

        return Inertia::render('operational/schedules/index', [
            'schedules' => $schedules->through(fn (OperationalSchedule $schedule) => $this->summary($schedule)),
            'filters' => ['search' => $search],
            'canCreate' => $actor->can('create', OperationalSchedule::class),
        ]);
    }

    public function create(
        Request $request,
        OperationalScheduleAuthorization $authorization,
        FleetUnitAuthorization $fleetUnitAuthorization,
    ): Response {
        Gate::authorize('create', OperationalSchedule::class);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        return Inertia::render('operational/schedules/create', [
            'customers' => $authorization->customerReferenceQuery($actor)
                ->orderBy('name')->get(),
            'units' => $fleetUnitAuthorization->visibleQuery($actor)
                ->select(['id', 'unit_code', 'license_plate', 'unit_name'])
                ->orderBy('unit_code')->get(),
            'timezone' => config('app.timezone'),
        ]);
    }

    public function store(StoreOperationalScheduleRequest $request, OperationalScheduleService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $schedule = $service->create($request->validated(), $actor, $request);

        return to_route('operational.schedules.show', $schedule)->with('status', 'Draft Schedule berhasil dicatat.');
    }

    public function show(OperationalSchedule $operationalSchedule): Response
    {
        Gate::authorize('view', $operationalSchedule);
        $operationalSchedule->load([
            'customer:id,customer_code,name',
            'fleetUnit:id,unit_code,license_plate,unit_name',
            'creator:id,name',
        ]);

        return Inertia::render('operational/schedules/show', [
            'schedule' => $this->summary($operationalSchedule) + [
                'driver_name' => $operationalSchedule->driver_name,
                'route_description' => $operationalSchedule->route_description,
                'created_by' => $operationalSchedule->creator?->name,
                'created_at' => $operationalSchedule->created_at,
            ],
        ]);
    }

    /** @return array<string, mixed> */
    private function summary(OperationalSchedule $schedule): array
    {
        return [
            'id' => $schedule->id,
            'schedule_reference' => $schedule->schedule_reference,
            'scheduled_at' => CarbonImmutable::parse((string) $schedule->getRawOriginal('scheduled_at'))
                ->utc()->format('Y-m-d\TH:i:s.v\Z'),
            'customer' => [
                'id' => $schedule->customer->id,
                'customer_code' => $schedule->customer->customer_code,
                'name' => $schedule->customer->name,
            ],
            'unit' => [
                'id' => $schedule->fleetUnit->id,
                'unit_code' => $schedule->fleetUnit->unit_code,
                'license_plate' => $schedule->fleetUnit->license_plate,
                'unit_name' => $schedule->fleetUnit->unit_name,
            ],
            'driver_name' => $schedule->driver_name,
            'route_description' => $schedule->route_description,
            'status' => $schedule->status,
        ];
    }
}
