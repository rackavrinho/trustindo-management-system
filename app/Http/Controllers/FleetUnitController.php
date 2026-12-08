<?php

namespace App\Http\Controllers;

use App\Http\Requests\FleetUnits\StoreFleetUnitRequest;
use App\Models\FleetUnit;
use App\Models\User;
use App\Services\BusinessDraftDataLifecycle;
use App\Services\FleetUnitAuthorization;
use App\Services\FleetUnitService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class FleetUnitController extends Controller
{
    public function index(Request $request, FleetUnitAuthorization $authorization, BusinessDraftDataLifecycle $lifecycle): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        Gate::authorize('viewAny', FleetUnit::class);

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'view' => ['nullable', 'in:active,deleted'],
        ]);
        $search = trim((string) ($validated['search'] ?? ''));
        $view = $validated['view'] ?? 'active';
        $canManageDeleted = $lifecycle->canViewDeleted($actor, 'fleet-unit');
        abort_if($view === 'deleted' && ! $canManageDeleted, 403);
        $query = $authorization->visibleQuery($actor);
        if ($view === 'deleted') {
            $query->withTrashed()->onlyTrashed();
        }
        $units = $query
            ->when($search !== '', function ($query) use ($search): void {
                $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
                $term = '%'.$escaped.'%';
                $query->where(function ($query) use ($term): void {
                    $query->whereRaw("unit_code ILIKE ? ESCAPE '!'", [$term])
                        ->orWhereRaw("license_plate ILIKE ? ESCAPE '!'", [$term])
                        ->orWhereRaw("unit_name ILIKE ? ESCAPE '!'", [$term]);
                });
            })
            ->orderBy('unit_code')->orderBy('id')->paginate(10)->withQueryString();

        return Inertia::render('operational/fleet-units/index', [
            'units' => $units->through(fn (FleetUnit $unit) => [
                'id' => $unit->id,
                'unit_code' => $unit->unit_code,
                'license_plate' => $unit->license_plate,
                'unit_name' => $unit->unit_name,
                'created_at' => $unit->created_at,
                'canDelete' => $view === 'active' && $lifecycle->canDelete($actor, $unit),
                'canRestore' => $view === 'deleted' && $lifecycle->canRestore($actor, $unit),
            ]),
            'filters' => ['search' => $search, 'view' => $view],
            'canCreate' => $actor->can('create', FleetUnit::class),
            'canManageDeleted' => $canManageDeleted,
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', FleetUnit::class);

        return Inertia::render('operational/fleet-units/create');
    }

    public function store(StoreFleetUnitRequest $request, FleetUnitService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $unit = $service->create($request->validated(), $actor, $request);

        return to_route('operational.fleet-units.show', $unit)->with('status', 'Unit berhasil dicatat.');
    }

    public function show(FleetUnit $fleetUnit): Response
    {
        Gate::authorize('view', $fleetUnit);
        $fleetUnit->load('creator:id,name');

        return Inertia::render('operational/fleet-units/show', [
            'unit' => [
                'id' => $fleetUnit->id,
                'unit_code' => $fleetUnit->unit_code,
                'license_plate' => $fleetUnit->license_plate,
                'unit_name' => $fleetUnit->unit_name,
                'creator' => $fleetUnit->creator?->name,
                'created_at' => $fleetUnit->created_at,
            ],
        ]);
    }
}
