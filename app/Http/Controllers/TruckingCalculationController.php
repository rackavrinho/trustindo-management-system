<?php

namespace App\Http\Controllers;

use App\Http\Requests\Trucking\StoreTruckingCalculationRequest;
use App\Models\Quotation;
use App\Models\TruckingCalculation;
use App\Models\User;
use App\Services\BusinessDraftDataLifecycle;
use App\Services\CustomerAuthorization;
use App\Services\QuotationDepartmentOwnership;
use App\Services\TruckingCalculationAuthorization;
use App\Services\TruckingCalculationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TruckingCalculationController extends Controller
{
    public function index(Request $request, TruckingCalculationAuthorization $authorization, BusinessDraftDataLifecycle $lifecycle): Response
    {
        Gate::authorize('viewAny', TruckingCalculation::class);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'view' => ['nullable', 'in:active,deleted'],
        ]);
        $search = trim((string) ($validated['search'] ?? ''));
        $view = $validated['view'] ?? 'active';
        $canManageDeleted = $lifecycle->canViewDeleted($actor, 'trucking-calculation');
        abort_if($view === 'deleted' && ! $canManageDeleted, 403);
        $query = $authorization->visibleQuery($actor);
        if ($view === 'deleted') {
            $query->withTrashed()->onlyTrashed();
        }
        $items = $query
            ->with(['customer:id,name', 'creator:id,name'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('calculation_uuid', 'ilike', "%{$search}%")
                        ->orWhere('vehicle_unit', 'ilike', "%{$search}%")
                        ->orWhereHas('customer', fn ($customerQuery) => $customerQuery->whereLike('name', "%{$search}%"));
                });
            })
            ->latest('id')->paginate(15)->withQueryString()
            ->through(fn (TruckingCalculation $item) => $this->summary($item) + [
                'canDelete' => $view === 'active' && $lifecycle->canDelete($actor, $item),
                'canRestore' => $view === 'deleted' && $lifecycle->canRestore($actor, $item),
            ]);

        return Inertia::render('sales/trucking/index', [
            'calculations' => $items,
            'filters' => ['search' => $search, 'view' => $view],
            'canCreate' => $request->user()?->can('create', TruckingCalculation::class) ?? false,
            'canManageDeleted' => $canManageDeleted,
            'quotation_contract' => [
                'calculation_uuid' => 'stable snapshot identifier',
                'currency' => 'IDR',
                'selling_price' => 'decimal string',
                'input_snapshot' => 'immutable input payload',
                'result_snapshot' => 'immutable calculated result payload',
            ],
        ]);
    }

    public function create(Request $request, CustomerAuthorization $customers, QuotationDepartmentOwnership $ownership): Response
    {
        Gate::authorize('create', TruckingCalculation::class);
        $actor = $request->user();

        return Inertia::render('sales/trucking/create', [
            'customers' => $actor instanceof User && $customers->canViewAny($actor)
                ? $customers->visibleQuery($actor)->orderBy('name')->get(['id', 'name'])
                : [],
            'departments' => $actor instanceof User ? $ownership->calculationOptions($actor) : [],
            'departmentOwnershipEnabled' => $ownership->enabled(),
            'canChooseDepartment' => $actor instanceof User && ! $actor->hasRole('user'),
        ]);
    }

    public function show(TruckingCalculation $truckingCalculation): Response
    {
        Gate::authorize('view', $truckingCalculation);

        $root = $truckingCalculation;
        while ($root->recalculated_from_id !== null) {
            $parent = TruckingCalculation::query()->find($root->recalculated_from_id);
            if (! $parent) {
                break;
            }
            $root = $parent;
        }
        $authorization = app(TruckingCalculationAuthorization::class);
        $historyIds = [$root->id];
        $frontier = $historyIds;
        while ($frontier !== []) {
            $frontier = $authorization->visibleQuery(request()->user())
                ->whereIn('recalculated_from_id', $frontier)
                ->pluck('id')->map(fn ($id) => (int) $id)->all();
            $historyIds = array_merge($historyIds, $frontier);
        }
        $history = $authorization->visibleQuery(request()->user())
            ->whereIn('id', $historyIds)
            ->with('customer:id,name')->orderBy('id')->get()
            ->map(fn (TruckingCalculation $item) => $this->summary($item));

        return Inertia::render('sales/trucking/show', [
            'calculation' => $this->details($truckingCalculation->load(['customer:id,name', 'creator:id,name'])),
            'history' => $history,
            'canCreateQuotation' => request()->user()?->can('create', Quotation::class) ?? false,
        ]);
    }

    public function store(StoreTruckingCalculationRequest $request, TruckingCalculationService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $calculation = $service->create($request->validated(), $actor, $request);

        return to_route('sales.trucking.show', $calculation)->with('status', 'Kalkulasi trucking berhasil disimpan.');
    }

    public function recalculate(StoreTruckingCalculationRequest $request, TruckingCalculation $truckingCalculation, TruckingCalculationService $service): RedirectResponse
    {
        Gate::authorize('view', $truckingCalculation);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $calculation = $service->create($request->validated(), $actor, $request, $truckingCalculation);

        return to_route('sales.trucking.show', $calculation)->with('status', 'Kalkulasi ulang disimpan sebagai snapshot baru.');
    }

    /** @return array<string, mixed> */
    private function summary(TruckingCalculation $item): array
    {
        $input = json_decode(json_encode($item->input_snapshot, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        $input = is_array($input) ? $input : [];
        $pickup = is_array($input['pickup'] ?? null) ? $input['pickup'] : [];
        $destinations = is_array($input['destinations'] ?? null) ? $input['destinations'] : [];

        return [
            'id' => $item->id,
            'calculation_uuid' => $item->calculation_uuid,
            'customer' => $item->customer?->name,
            'vehicle_unit' => $item->vehicle_unit,
            'pickup' => is_string($pickup['name'] ?? null) ? $pickup['name'] : null,
            'destination_count' => count($destinations),
            'currency' => $item->currency,
            'total_capital' => $item->total_capital,
            'selling_price' => $item->selling_price,
            'created_by' => $item->creator?->name,
            'created_at' => $item->created_at,
        ];
    }

    /** @return array<string, mixed> */
    private function details(TruckingCalculation $item): array
    {
        return $this->summary($item) + [
            'customer_id' => $item->customer_id,
            'created_by_id' => $item->created_by,
            'status' => $item->status,
            'input_snapshot' => $item->input_snapshot,
            'cost_breakdown_snapshot' => $item->cost_breakdown_snapshot,
            'result_snapshot' => $item->result_snapshot,
            'recalculated_from_id' => $item->recalculated_from_id,
            'updated_at' => $item->updated_at,
        ];
    }
}
