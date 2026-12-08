<?php

namespace App\Http\Controllers;

use App\Http\Requests\OperationalReconciliations\StoreOperationalReconciliationRequest;
use App\Models\OperationalReconciliation;
use App\Models\User;
use App\Services\OperationalReconciliationAuthorization;
use App\Services\OperationalReconciliationPrintData;
use App\Services\OperationalReconciliationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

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

    public function show(OperationalReconciliation $operationalReconciliation, OperationalReconciliationPrintData $printData): Response
    {
        Gate::authorize('view', $operationalReconciliation);
        $operationalReconciliation->load([
            'customer:id,name,customer_code',
            'deliveryNotes:id,delivery_uuid,customer_id,delivery_date,operational_schedule_id,origin_address,destination_address,vehicle_details,driver_name,delivery_snapshot',
            'deliveryNotes.operationalSchedule:id,schedule_reference,customer_id,quotation_id',
            'deliveryNotes.operationalSchedule.quotation:id,quotation_uuid,customer_id,status,trucking_calculation_id,trading_calculation_id',
        ]);

        return Inertia::render('operational/reconciliations/show', ['reconciliation' => [
            'id' => $operationalReconciliation->id, 'reconciliation_uuid' => $operationalReconciliation->reconciliation_uuid,
            'customer' => $operationalReconciliation->customer?->name,
            'delivery_notes' => $operationalReconciliation->deliveryNotes->map(fn ($n) => [
                'delivery_uuid' => $n->delivery_uuid, 'delivery_date' => $n->getRawOriginal('delivery_date'),
                'schedule_reference' => $n->operationalSchedule?->schedule_reference,
                'quotation_uuid' => $n->operationalSchedule?->quotation?->quotation_uuid,
            ])->values(),
        ], 'canPrintPreview' => $printData->resolve($operationalReconciliation) !== null]);
    }

    public function printPreview(
        Request $request,
        OperationalReconciliation $operationalReconciliation,
        OperationalReconciliationPrintData $printData,
    ): HttpResponse {
        Gate::authorize('view', $operationalReconciliation);
        $document = $printData->resolve($operationalReconciliation);
        abort_unless($document !== null, 404);

        $profile = DB::table('company_profiles')->select(['name', 'address', 'email', 'phone'])->find(1);
        abort_unless($profile instanceof \stdClass, 404);
        $response = Inertia::render('documents/operational-reconciliation-print', [
            'company' => [
                'name' => $profile->name,
                'address' => $profile->address,
                'email' => $profile->email,
                'phone' => $profile->phone,
                'logoUrl' => '/brand/trustindo-logo-v2.jpeg',
            ],
            'document' => $document,
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        $response->headers->set('Pragma', 'no-cache');

        return $response;
    }
}
