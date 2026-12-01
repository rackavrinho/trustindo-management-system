<?php

namespace App\Http\Controllers;

use App\Http\Requests\OperationalReconciliations\StoreOperationalReconciliationRequest;
use App\Models\OperationalReconciliation;
use App\Models\User;
use App\Services\OperationalReconciliationAuthorization;
use App\Services\OperationalReconciliationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class OperationalReconciliationController extends Controller
{
    public function index(Request $request, OperationalReconciliationAuthorization $authorization): Response
    {
        Gate::authorize('viewAny', OperationalReconciliation::class);
        $rows = $authorization->visibleQuery($request->user())->with('customer:id,name')->latest('id')->paginate(15)->through(fn (OperationalReconciliation $r): array => [
            'id' => $r->id, 'reconciliation_uuid' => $r->reconciliation_uuid, 'customer' => $r->customer?->name,
            'delivery_note_count' => $r->deliveryNotes()->count(), 'created_at' => $r->created_at,
        ]);

        return Inertia::render('operational/reconciliations/index', ['reconciliations' => $rows, 'canCreate' => $request->user()?->can('create', OperationalReconciliation::class) ?? false]);
    }

    public function create(Request $request, OperationalReconciliationAuthorization $authorization): Response
    {
        Gate::authorize('create', OperationalReconciliation::class);
        $notes = $authorization->availableDeliveryNotes($request->user())->with(['customer:id,name', 'operationalSchedule:id,schedule_reference,quotation_id'])->latest('id')->get();

        return Inertia::render('operational/reconciliations/create', ['deliveryNotes' => $notes->map(fn ($n) => [
            'id' => $n->id, 'delivery_uuid' => $n->delivery_uuid, 'delivery_date' => $n->getRawOriginal('delivery_date'),
            'customer_id' => $n->customer_id, 'customer' => $n->customer?->name,
            'schedule_reference' => $n->operationalSchedule?->schedule_reference,
        ])->values()]);
    }

    public function store(StoreOperationalReconciliationRequest $request, OperationalReconciliationService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $r = $service->create($request->validated(), $actor, $request);

        return to_route('operational.reconciliations.show', $r)->with('status', 'Rekonsil operasional tercatat.');
    }

    public function show(OperationalReconciliation $operationalReconciliation): Response
    {
        Gate::authorize('view', $operationalReconciliation);
        $operationalReconciliation->load(['customer:id,name', 'deliveryNotes:id,delivery_uuid,customer_id,delivery_date,operational_schedule_id', 'deliveryNotes.operationalSchedule:id,schedule_reference,quotation_id', 'deliveryNotes.operationalSchedule.quotation:id,quotation_uuid']);

        return Inertia::render('operational/reconciliations/show', ['reconciliation' => [
            'id' => $operationalReconciliation->id, 'reconciliation_uuid' => $operationalReconciliation->reconciliation_uuid,
            'customer' => $operationalReconciliation->customer?->name,
            'delivery_notes' => $operationalReconciliation->deliveryNotes->map(fn ($n) => [
                'delivery_uuid' => $n->delivery_uuid, 'delivery_date' => $n->getRawOriginal('delivery_date'),
                'schedule_reference' => $n->operationalSchedule?->schedule_reference,
                'quotation_uuid' => $n->operationalSchedule?->quotation?->quotation_uuid,
            ])->values(),
        ]]);
    }
}
