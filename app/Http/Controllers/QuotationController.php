<?php

namespace App\Http\Controllers;

use App\Http\Requests\Quotations\StoreQuotationRequest;
use App\Models\Quotation;
use App\Models\TradingCalculation;
use App\Models\TruckingCalculation;
use App\Models\User;
use App\Services\BusinessDraftDataLifecycle;
use App\Services\QuotationAuthorization;
use App\Services\QuotationReleaseService;
use App\Services\QuotationService;
use App\Services\TradingCalculationAuthorization;
use App\Services\TruckingCalculationAuthorization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class QuotationController extends Controller
{
    public function index(Request $request, QuotationAuthorization $authorization, BusinessDraftDataLifecycle $lifecycle): Response
    {
        Gate::authorize('viewAny', Quotation::class);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $validated = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'view' => ['nullable', 'in:active,deleted']]);
        $view = $validated['view'] ?? 'active';
        abort_if($view === 'deleted' && ! $lifecycle->enabled(), 404);
        $search = trim((string) ($validated['search'] ?? ''));
        $query = $authorization->visibleQuery($actor);
        $query = $view === 'deleted' ? $query->onlyTrashed() : $query;
        $quotations = $query
            ->with(['customer:id,name', 'creator:id,name'])
            ->when($search !== '', function ($query) use ($search, $actor): void {
                $query->where(function ($query) use ($search, $actor): void {
                    $query->where('quotation_uuid', 'ilike', "%{$search}%")
                        ->orWhere('title', 'ilike', "%{$search}%")
                        ->orWhereHas('customer', fn ($customerQuery) => $customerQuery->whereLike('name', "%{$search}%"));
                    if ($actor->hasRole('super_admin') || $actor->hasRole('admin')) {
                        $query->orWhereRaw("source_snapshot->>'calculation_uuid' ILIKE ?", ["%{$search}%"])
                            ->orWhereHas('tradingCalculation', fn ($sourceQuery) => $sourceQuery->whereLike('transaction_name', "%{$search}%"));
                    }
                });
            })
            ->latest('id')->paginate(15)->withQueryString()
            ->through(fn (Quotation $quotation) => $this->summary($quotation, $authorization->canViewSensitiveDetails($actor, $quotation)) + [
                'canDelete' => $view === 'active' && $lifecycle->canDelete($actor, $quotation),
                'canRestore' => $view === 'deleted' && $lifecycle->canRestore($actor, $quotation),
            ]);

        return Inertia::render('sales/quotations/index', [
            'quotations' => $quotations,
            'canCreate' => $actor->can('create', Quotation::class),
            'canManageDeleted' => $lifecycle->enabled(),
            'filters' => ['search' => $search, 'view' => $view],
            'status' => ['draft' => 'Draft'],
            'quotation_contract' => [
                'quotation_uuid' => 'stable quotation identifier',
                'source_type' => ['trucking', 'trading'],
                'source_calculation_uuid' => 'immutable source snapshot identifier',
                'customer_purchase_order_id' => 'reserved nullable link for future Customer PO module',
            ],
        ]);
    }

    public function create(Request $request, TruckingCalculationAuthorization $trucking, TradingCalculationAuthorization $trading): Response
    {
        Gate::authorize('create', Quotation::class);
        $actor = $request->user();

        return Inertia::render('sales/quotations/create', [
            'truckingSources' => $actor instanceof User ? $trucking->visibleQuery($actor)->whereNotNull('customer_id')->with('customer:id,name')->latest('id')->get()->map(fn (TruckingCalculation $item) => [
                'id' => $item->id, 'calculation_uuid' => $item->calculation_uuid, 'customer_id' => $item->customer_id,
                'customer' => $item->customer?->name, 'currency' => $item->currency, 'total_amount' => $item->selling_price,
            ]) : [],
            'tradingSources' => $actor instanceof User ? $trading->visibleQuery($actor)->whereNotNull('customer_id')->with('customer:id,name')->latest('id')->get()->map(fn (TradingCalculation $item) => [
                'id' => $item->id, 'calculation_uuid' => $item->calculation_uuid, 'transaction_name' => $item->transaction_name,
                'customer_id' => $item->customer_id, 'customer' => $item->customer?->name, 'currency' => $item->currency, 'total_amount' => $item->selling_price,
            ]) : [],
        ]);
    }

    public function show(Request $request, Quotation $quotation, QuotationAuthorization $authorization): Response
    {
        Gate::authorize('view', $quotation);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $canViewSensitiveDetails = $authorization->canViewSensitiveDetails($actor, $quotation);

        return Inertia::render('sales/quotations/show', [
            'quotation' => $this->details($quotation->load($canViewSensitiveDetails ? [
                'customer:id,name,customer_code',
                'creator:id,name',
                'truckingCalculation',
                'tradingCalculation',
                'releaser:id,name',
            ] : ['customer:id,name']), $canViewSensitiveDetails),
            'canRelease' => $request->user()?->can('release', $quotation) ?? false,
            'statusMessage' => $request->session()->get('status'),
        ]);
    }

    public function release(Request $request, Quotation $quotation, QuotationReleaseService $service): RedirectResponse
    {
        Gate::authorize('release', $quotation);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $released = $service->release($quotation, $actor, $request);

        return to_route('sales.quotations.show', $quotation)
            ->with('status', $released ? 'Quotation berhasil di-release.' : 'Quotation sudah berstatus released.');
    }

    public function store(StoreQuotationRequest $request, QuotationService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $quotation = $service->createDraft($request->validated(), $actor, $request);

        return to_route('sales.quotations.show', $quotation)->with('status', 'Draft quotation berhasil dibuat.');
    }

    /** @return array<string, mixed> */
    private function summary(Quotation $quotation, bool $sensitive = true): array
    {
        $source = json_decode(json_encode($quotation->source_snapshot, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        $source = is_array($source) ? $source : [];

        $summary = [
            'id' => $quotation->id,
            'quotation_uuid' => $quotation->quotation_uuid,
            'title' => $quotation->title,
            'customer' => $quotation->customer?->name,
            'source_type' => $source['type'] ?? null,
            'status' => $quotation->status,
            'currency' => $quotation->currency,
            'total_amount' => $quotation->total_amount,
            'created_at' => $quotation->created_at,
        ];
        if ($sensitive) {
            $summary['source_calculation_uuid'] = $source['calculation_uuid'] ?? null;
            $summary['created_by'] = $quotation->creator?->name;
        }

        return $summary;
    }

    /** @return array<string, mixed> */
    private function details(Quotation $quotation, bool $sensitive = true): array
    {
        $summary = $this->summary($quotation, $sensitive);
        $summary['sensitive_details'] = $sensitive;
        if (! $sensitive) {
            return $summary;
        }

        return $summary + [
            'customer_id' => $quotation->customer_id,
            'customer_snapshot' => $quotation->customer_snapshot,
            'source_snapshot' => $quotation->source_snapshot,
            'price_snapshot' => $quotation->price_snapshot,
            'customer_purchase_order_id' => $quotation->customer_purchase_order_id,
            'created_by_id' => $quotation->created_by,
            'released_at' => $quotation->released_at,
            'released_by' => $quotation->releaser?->name,
            'updated_at' => $quotation->updated_at,
        ];
    }
}
