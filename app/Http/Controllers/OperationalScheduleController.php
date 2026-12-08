<?php

namespace App\Http\Controllers;

use App\Http\Requests\OperationalSchedules\StoreOperationalScheduleRequest;
use App\Models\OperationalSchedule;
use App\Models\User;
use App\Services\BusinessDraftDataLifecycle;
use App\Services\DeliveryNoteAuthorization;
use App\Services\FleetUnitAuthorization;
use App\Services\OperationalScheduleAuthorization;
use App\Services\OperationalScheduleService;
use App\Services\QuotationDepartmentOwnership;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class OperationalScheduleController extends Controller
{
    public function index(Request $request, OperationalScheduleAuthorization $authorization, BusinessDraftDataLifecycle $lifecycle): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        Gate::authorize('viewAny', OperationalSchedule::class);

        $validated = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'view' => ['nullable', 'in:active,deleted']]);
        $view = $validated['view'] ?? 'active';
        abort_if($view === 'deleted' && ! $lifecycle->enabled(), 404);
        $search = trim((string) ($validated['search'] ?? ''));
        $query = $authorization->visibleQuery($actor);
        $query = $view === 'deleted' ? $query->onlyTrashed() : $query;
        $schedules = $query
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
            'schedules' => $schedules->through(fn (OperationalSchedule $schedule) => $this->summary($schedule) + [
                'canDelete' => $view === 'active' && $lifecycle->canDelete($actor, $schedule),
                'canRestore' => $view === 'deleted' && $lifecycle->canRestore($actor, $schedule),
            ]),
            'filters' => ['search' => $search, 'view' => $view],
            'canCreate' => $actor->can('create', OperationalSchedule::class),
            'canManageDeleted' => $lifecycle->enabled(),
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
            'quotations' => $authorization->canReferenceQuotation($actor)
                ? $authorization->quotationReferenceQuery($actor)
                    ->select(['id', 'quotation_uuid', 'customer_id', 'title'])
                    ->orderByDesc('released_at')->get()
                    ->map(fn ($quotation): array => [
                        'id' => $quotation->id,
                        'quotation_uuid' => $quotation->quotation_uuid,
                        'customer_id' => $quotation->customer_id,
                        'title' => $quotation->title,
                    ])->values()
                : [],
            'canReferenceQuotation' => $authorization->canReferenceQuotation($actor),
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

    public function show(
        Request $request,
        OperationalSchedule $operationalSchedule,
        OperationalScheduleAuthorization $authorization,
        DeliveryNoteAuthorization $deliveryNoteAuthorization,
        QuotationDepartmentOwnership $ownership,
    ): Response {
        Gate::authorize('view', $operationalSchedule);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $quotationColumns = ['id', 'quotation_uuid', 'title', 'customer_id', 'trucking_calculation_id', 'trading_calculation_id', 'status'];
        if ($ownership->enabled() && $ownership->schemaReady()) {
            $quotationColumns[] = 'department_id';
        }
        $operationalSchedule->load([
            'customer:id,customer_code,name',
            'fleetUnit:id,unit_code,license_plate,unit_name',
            'creator:id,name',
            'quotation:'.implode(',', $quotationColumns),
        ]);

        return Inertia::render('operational/schedules/show', [
            'schedule' => $this->summary($operationalSchedule) + [
                'driver_name' => $operationalSchedule->driver_name,
                'route_description' => $operationalSchedule->route_description,
                'created_by' => $operationalSchedule->creator?->name,
                'created_at' => $operationalSchedule->created_at,
                'quotation' => $authorization->canViewQuotationReference($actor, $operationalSchedule->quotation)
                    ? $operationalSchedule->quotation?->only(['id', 'quotation_uuid', 'title', 'customer_id'])
                    : null,
                'deliveryNotes' => $deliveryNoteAuthorization->deliveryNotesForSchedule($actor, $operationalSchedule)
                    ->orderByDesc('delivery_date')->get(['id', 'delivery_uuid', 'delivery_date', 'status'])
                    ->map(fn ($deliveryNote): array => [
                        'id' => $deliveryNote->id,
                        'delivery_uuid' => $deliveryNote->delivery_uuid,
                        'delivery_date' => $deliveryNote->getRawOriginal('delivery_date'),
                        'status' => $deliveryNote->status,
                    ])->values(),
                'canViewDeliveryNotes' => $deliveryNoteAuthorization->canViewOperationalAny($actor),
                'canCreateDeliveryNote' => $deliveryNoteAuthorization->canCreateOperational($actor),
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
