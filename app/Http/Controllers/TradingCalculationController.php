<?php

namespace App\Http\Controllers;

use App\Http\Requests\Trading\StoreTradingCalculationRequest;
use App\Models\Quotation;
use App\Models\TradingCalculation;
use App\Models\User;
use App\Services\BusinessDraftDataLifecycle;
use App\Services\CustomerAuthorization;
use App\Services\QuotationDepartmentOwnership;
use App\Services\TradingCalculationAuthorization;
use App\Services\TradingCalculationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TradingCalculationController extends Controller
{
    public function index(Request $request, TradingCalculationAuthorization $authorization, BusinessDraftDataLifecycle $lifecycle): Response
    {
        Gate::authorize('viewAny', TradingCalculation::class);
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', 'in:draft,ready_for_review,approved,revision_required'],
            'view' => ['nullable', 'in:active,deleted'],
        ]);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $search = trim((string) ($validated['search'] ?? ''));
        $view = $validated['view'] ?? 'active';
        $canManageDeleted = $lifecycle->canViewDeleted($actor, 'trading-calculation');
        abort_if($view === 'deleted' && ! $canManageDeleted, 403);

        $query = $authorization->visibleQuery($actor);
        if ($view === 'deleted') {
            $query->withTrashed()->onlyTrashed();
        }
        $calculations = $query
            ->with(['customer:id,name', 'creator:id,name'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->whereLike('transaction_name', "%{$search}%")
                        ->orWhereHas('customer', fn ($customerQuery) => $customerQuery->whereLike('name', "%{$search}%"));
                });
            })
            ->when(isset($validated['status']), fn ($query) => $query->where('status', $validated['status']))
            ->latest('id')->paginate(15)->withQueryString()
            ->through(fn (TradingCalculation $item) => $this->summary($item) + [
                'canDelete' => $view === 'active' && $lifecycle->canDelete($actor, $item),
                'canRestore' => $view === 'deleted' && $lifecycle->canRestore($actor, $item),
            ]);

        return Inertia::render('sales/trading/index', [
            'calculations' => $calculations,
            'canCreate' => $request->user()?->can('create', TradingCalculation::class) ?? false,
            'filters' => ['search' => $search, 'status' => $validated['status'] ?? null, 'view' => $view],
            'canManageDeleted' => $canManageDeleted,
            'quotation_contract' => [
                'calculation_uuid' => 'stable snapshot identifier',
                'currency' => 'IDR',
                'selling_price' => 'decimal string',
                'input_snapshot' => 'immutable input payload',
                'items_snapshot' => 'immutable item payload',
                'costs_snapshot' => 'immutable additional cost payload',
                'result_snapshot' => 'immutable calculated result payload',
            ],
            'statuses' => [
                'draft' => 'Draft',
                'ready_for_review' => 'Siap Ditinjau',
                'approved' => 'Disetujui',
                'revision_required' => 'Perlu Revisi',
            ],
        ]);
    }

    public function create(Request $request, CustomerAuthorization $customers, QuotationDepartmentOwnership $ownership): Response
    {
        Gate::authorize('create', TradingCalculation::class);
        $actor = $request->user();

        return Inertia::render('sales/trading/create', [
            'customers' => $actor instanceof User && $customers->canViewAny($actor)
                ? $customers->visibleQuery($actor)->orderBy('name')->get(['id', 'name'])
                : [],
            'departments' => $actor instanceof User ? $ownership->calculationOptions($actor) : [],
            'departmentOwnershipEnabled' => $ownership->enabled(),
            'canChooseDepartment' => $actor instanceof User && ! $actor->hasRole('user'),
        ]);
    }

    public function show(TradingCalculation $tradingCalculation): Response
    {
        Gate::authorize('view', $tradingCalculation);
        $root = $tradingCalculation;
        while ($root->recalculated_from_id !== null) {
            $parent = TradingCalculation::query()->find($root->recalculated_from_id);
            if (! $parent) {
                break;
            }
            $root = $parent;
        }
        $authorization = app(TradingCalculationAuthorization::class);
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
            ->map(fn (TradingCalculation $item) => $this->summary($item));

        return Inertia::render('sales/trading/show', [
            'calculation' => $this->details($tradingCalculation->load(['customer:id,name', 'creator:id,name'])),
            'history' => $history,
            'canCreateQuotation' => request()->user()?->can('create', Quotation::class) ?? false,
            'statuses' => [
                'draft' => 'Draft',
                'ready_for_review' => 'Siap Ditinjau',
                'approved' => 'Disetujui',
                'revision_required' => 'Perlu Revisi',
            ],
        ]);
    }

    public function store(StoreTradingCalculationRequest $request, TradingCalculationService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $calculation = $service->create($request->validated(), $actor, $request);

        return to_route('sales.trading.show', $calculation)->with('status', 'Kalkulasi trading berhasil disimpan.');
    }

    public function recalculate(StoreTradingCalculationRequest $request, TradingCalculation $tradingCalculation, TradingCalculationService $service): RedirectResponse
    {
        Gate::authorize('view', $tradingCalculation);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $calculation = $service->create($request->validated(), $actor, $request, $tradingCalculation);

        return to_route('sales.trading.show', $calculation)->with('status', 'Kalkulasi ulang disimpan sebagai snapshot baru.');
    }

    /** @return array<string, mixed> */
    private function summary(TradingCalculation $item): array
    {
        return [
            'id' => $item->id,
            'calculation_uuid' => $item->calculation_uuid,
            'transaction_name' => $item->transaction_name,
            'customer' => $item->customer?->name,
            'status' => $item->status,
            'currency' => $item->currency,
            'total_capital' => $item->total_capital,
            'selling_price' => $item->selling_price,
            'created_by' => $item->creator?->name,
            'created_at' => $item->created_at,
        ];
    }

    /** @return array<string, mixed> */
    private function details(TradingCalculation $item): array
    {
        return $this->summary($item) + [
            'customer_id' => $item->customer_id,
            'created_by_id' => $item->created_by,
            'input_snapshot' => $item->input_snapshot,
            'items_snapshot' => $item->items_snapshot,
            'costs_snapshot' => $item->costs_snapshot,
            'result_snapshot' => $item->result_snapshot,
            'recalculated_from_id' => $item->recalculated_from_id,
            'updated_at' => $item->updated_at,
        ];
    }
}
