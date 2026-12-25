<?php

namespace App\Http\Controllers;

use App\Http\Requests\ServiceCompletions\StoreServiceCompletionRequest;
use App\Models\CustomerPurchaseOrder;
use App\Models\ServiceCompletionRecord;
use App\Models\User;
use App\Services\CustomerPurchaseOrderAuthorization;
use App\Services\ServiceCompletionAuthorization;
use App\Services\ServiceCompletionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ServiceCompletionController extends Controller
{
    public function index(Request $request, ServiceCompletionAuthorization $authorization): Response
    {
        Gate::authorize('viewAny', ServiceCompletionRecord::class);
        $validated = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $search = trim((string) ($validated['search'] ?? ''));
        $records = $authorization->visibleQuery($request->user())
            ->with(['customer:id,name', 'purchaseOrder:id,external_po_number', 'creator:id,name'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('completion_uuid', 'ilike', "%{$search}%")
                        ->orWhereLike('service_description', "%{$search}%")
                        ->orWhereHas('purchaseOrder', fn ($poQuery) => $poQuery->whereLike('external_po_number', "%{$search}%"))
                        ->orWhereHas('customer', fn ($customerQuery) => $customerQuery->whereLike('name', "%{$search}%"));
                });
            })
            ->latest('id')->paginate(15)->withQueryString()
            ->through(fn (ServiceCompletionRecord $record) => $this->summary($record));

        return Inertia::render('sales/service-completions/index', [
            'serviceCompletions' => $records,
            'canCreate' => $request->user()?->can('create', ServiceCompletionRecord::class) ?? false,
            'filters' => ['search' => $search],
            'status' => ['recorded' => 'Dicatat'],
        ]);
    }

    public function create(Request $request, CustomerPurchaseOrderAuthorization $purchaseOrders): Response
    {
        Gate::authorize('create', ServiceCompletionRecord::class);
        $actor = $request->user();

        return Inertia::render('sales/service-completions/create', [
            'purchaseOrders' => $actor instanceof User
                ? $purchaseOrders->visibleQuery($actor)->with('customer:id,name')->latest('id')->get()->map(fn (CustomerPurchaseOrder $purchaseOrder) => [
                    'id' => $purchaseOrder->id,
                    'external_po_number' => $purchaseOrder->external_po_number,
                    'customer_id' => $purchaseOrder->customer_id,
                    'customer' => $purchaseOrder->customer?->name,
                ]) : [],
            'today' => now('Asia/Jakarta')->toDateString(),
        ]);
    }

    public function show(ServiceCompletionRecord $serviceCompletion): Response
    {
        Gate::authorize('view', $serviceCompletion);

        return Inertia::render('sales/service-completions/show', [
            'serviceCompletion' => $this->details($serviceCompletion->load([
                'customer:id,name,customer_code',
                'purchaseOrder:id,external_po_number,po_date,currency,order_amount',
                'creator:id,name',
            ])),
        ]);
    }

    public function store(StoreServiceCompletionRequest $request, ServiceCompletionService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $record = $service->create($request->validated(), $actor, $request);

        return to_route('sales.service-completions.show', $record)->with('status', 'Catatan penyelesaian jasa berhasil dibuat.');
    }

    /** @return array<string, mixed> */
    private function summary(ServiceCompletionRecord $record): array
    {
        return [
            'id' => $record->id,
            'completion_uuid' => $record->completion_uuid,
            'customer_purchase_order_id' => $record->customer_purchase_order_id,
            'external_po_number' => $record->purchaseOrder?->external_po_number,
            'customer' => $record->customer?->name,
            'completion_date' => $record->getRawOriginal('completion_date'),
            'service_description' => $record->service_description,
            'status' => $record->status,
            'created_by' => $record->creator?->name,
            'created_at' => $record->created_at,
        ];
    }

    /** @return array<string, mixed> */
    private function details(ServiceCompletionRecord $record): array
    {
        return $this->summary($record) + [
            'customer_id' => $record->customer_id,
            'created_by_id' => $record->created_by,
            'work_location' => $record->work_location,
            'recipient_name' => $record->recipient_name,
            'notes' => $record->notes,
            'customer_snapshot' => $record->customer_snapshot,
            'po_snapshot' => $record->po_snapshot,
            'service_snapshot' => $record->service_snapshot,
            'updated_at' => $record->updated_at,
        ];
    }
}
