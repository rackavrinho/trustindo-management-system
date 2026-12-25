<?php

namespace App\Http\Controllers;

use App\Http\Requests\DeliveryNotes\StoreDeliveryNoteRequest;
use App\Http\Requests\DeliveryNotes\StoreOperationalDeliveryNoteRequest;
use App\Models\CustomerPurchaseOrder;
use App\Models\DeliveryNote;
use App\Models\OperationalSchedule;
use App\Models\User;
use App\Services\CustomerPurchaseOrderAuthorization;
use App\Services\DeliveryNoteAuthorization;
use App\Services\DeliveryNoteService;
use App\Services\TradingDocumentEligibility;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class DeliveryNoteController extends Controller
{
    public function index(Request $request, DeliveryNoteAuthorization $authorization): Response
    {
        Gate::authorize('viewAny', DeliveryNote::class);
        $validated = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $search = trim((string) ($validated['search'] ?? ''));
        $deliveryNotes = $authorization->visibleQuery($request->user())
            ->with(['customer:id,name', 'purchaseOrder:id,external_po_number', 'creator:id,name'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('delivery_uuid', 'ilike', "%{$search}%")
                        ->orWhereHas('purchaseOrder', fn ($poQuery) => $poQuery->whereLike('external_po_number', "%{$search}%"))
                        ->orWhereHas('customer', fn ($customerQuery) => $customerQuery->whereLike('name', "%{$search}%"));
                });
            })
            ->latest('id')->paginate(15)->withQueryString()
            ->through(fn (DeliveryNote $note) => $this->summary($note));

        return Inertia::render('sales/delivery-notes/index', [
            'deliveryNotes' => $deliveryNotes,
            'canCreate' => $request->user()?->can('create', DeliveryNote::class) ?? false,
            'filters' => ['search' => $search],
            'status' => ['recorded' => 'Dicatat'],
        ]);
    }

    public function create(Request $request, CustomerPurchaseOrderAuthorization $purchaseOrders): Response
    {
        Gate::authorize('create', DeliveryNote::class);
        $actor = $request->user();

        return Inertia::render('sales/delivery-notes/create', [
            'purchaseOrders' => $actor instanceof User
                ? $purchaseOrders->visibleQuery($actor)->with('customer:id,name')->latest('id')->get()->map(fn (CustomerPurchaseOrder $purchaseOrder) => [
                    'id' => $purchaseOrder->id,
                    'external_po_number' => $purchaseOrder->external_po_number,
                    'customer_id' => $purchaseOrder->customer_id,
                    'customer' => $purchaseOrder->customer?->name,
                    'currency' => $purchaseOrder->currency,
                    'order_amount' => $purchaseOrder->order_amount,
                ]) : [],
            'today' => now('Asia/Jakarta')->toDateString(),
        ]);
    }

    public function createOperational(Request $request, DeliveryNoteAuthorization $authorization): Response
    {
        Gate::authorize('createOperational', DeliveryNote::class);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $schedules = $authorization->visibleSchedulesForOperational($actor)
            ->with(['customer:id,customer_code,name', 'fleetUnit:id,unit_code,license_plate', 'quotation:id,quotation_uuid,title'])
            ->orderByDesc('scheduled_at')->get()
            ->map(fn (OperationalSchedule $schedule): array => [
                'id' => $schedule->id,
                'schedule_reference' => $schedule->schedule_reference,
                'scheduled_at' => $schedule->getRawOriginal('scheduled_at'),
                'customer_id' => $schedule->customer_id,
                'customer_code' => $schedule->customer?->customer_code,
                'customer_name' => $schedule->customer?->name,
                'unit' => $schedule->fleetUnit?->license_plate,
                'driver_name' => $schedule->driver_name,
                'route_description' => $schedule->route_description,
                'quotation' => $schedule->quotation?->only(['quotation_uuid', 'title']),
            ])->values();

        $requestedSchedule = $request->query('schedule');
        $selectedScheduleId = is_string($requestedSchedule) && ctype_digit($requestedSchedule)
            && $schedules->contains(fn (array $schedule): bool => $schedule['id'] === (int) $requestedSchedule)
            ? (int) $requestedSchedule
            : null;

        return Inertia::render('operational/delivery-notes/create', [
            'schedules' => $schedules,
            'selectedScheduleId' => $selectedScheduleId,
            'today' => now('Asia/Jakarta')->toDateString(),
        ]);
    }

    public function show(DeliveryNote $deliveryNote, TradingDocumentEligibility $eligibility): Response
    {
        Gate::authorize('view', $deliveryNote);
        $deliveryNote->load('purchaseOrder.quotations');

        return Inertia::render('sales/delivery-notes/show', [
            'deliveryNote' => $this->details($deliveryNote->load([
                'customer:id,name,customer_code',
                'purchaseOrder:id,external_po_number,po_date,currency,order_amount',
                'creator:id,name',
                'items',
            ])),
            'canPrintPreview' => $deliveryNote->purchaseOrder !== null
                && $eligibility->customerPurchaseOrderIsTrading($deliveryNote->purchaseOrder),
        ]);
    }

    public function printPreview(DeliveryNote $deliveryNote, TradingDocumentEligibility $eligibility, Request $request): HttpResponse
    {
        Gate::authorize('view', $deliveryNote);
        $deliveryNote->load(['purchaseOrder.quotations', 'items']);
        abort_unless($deliveryNote->purchaseOrder !== null && $eligibility->customerPurchaseOrderIsTrading($deliveryNote->purchaseOrder), 404);

        $deliverySnapshot = $deliveryNote->delivery_snapshot ?? [];
        $itemRows = $deliveryNote->items->values()->map(fn ($item, int $index): array => [
            'description' => data_get($item->item_snapshot, 'description') ?? data_get($deliverySnapshot, "items.{$index}.description") ?? $item->description,
            'quantity' => data_get($item->item_snapshot, 'quantity') ?? data_get($deliverySnapshot, "items.{$index}.quantity") ?? $item->quantity,
            'unit' => data_get($item->item_snapshot, 'unit') ?? data_get($deliverySnapshot, "items.{$index}.unit") ?? $item->unit,
        ])->all();

        $response = Inertia::render('documents/sales-delivery-note-print', [
            'company' => $this->companyDocumentProfile(),
            'document' => [
                'id' => $deliveryNote->id,
                'reference' => $deliveryNote->delivery_uuid,
                'date' => data_get($deliverySnapshot, 'delivery_date') ?? $deliveryNote->getRawOriginal('delivery_date'),
                'status' => data_get($deliverySnapshot, 'status') ?? $deliveryNote->status,
                'customer' => data_get($deliveryNote->customer_snapshot, 'name') ?? $deliveryNote->customer?->name,
                'customerCode' => data_get($deliveryNote->customer_snapshot, 'customer_code'),
                'poNumber' => data_get($deliveryNote->po_snapshot, 'external_po_number') ?? $deliveryNote->purchaseOrder->external_po_number,
                'origin' => data_get($deliverySnapshot, 'origin_address') ?? $deliveryNote->origin_address,
                'destination' => data_get($deliverySnapshot, 'destination_address') ?? $deliveryNote->destination_address,
                'vehicle' => data_get($deliverySnapshot, 'vehicle_details') ?? $deliveryNote->vehicle_details,
                'driver' => data_get($deliverySnapshot, 'driver_name') ?? $deliveryNote->driver_name,
                'recipient' => data_get($deliverySnapshot, 'recipient_name') ?? $deliveryNote->recipient_name,
                'notes' => data_get($deliverySnapshot, 'notes') ?? $deliveryNote->notes,
                'items' => $itemRows,
            ],
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        $response->headers->set('Pragma', 'no-cache');

        return $response;
    }

    public function showOperational(DeliveryNote $deliveryNote): Response
    {
        Gate::authorize('viewOperational', $deliveryNote);
        $deliveryNote->load([
            'customer:id,customer_code,name',
            'operationalSchedule:id,schedule_reference,scheduled_at,customer_id,fleet_unit_id,driver_name,route_description,quotation_id',
            'operationalSchedule.fleetUnit:id,unit_code,license_plate,unit_name',
            'operationalSchedule.quotation:id,quotation_uuid,title',
        ]);
        $schedule = $deliveryNote->operationalSchedule;
        abort_unless($schedule instanceof OperationalSchedule, 404);

        return Inertia::render('operational/delivery-notes/show', [
            'deliveryNote' => [
                'id' => $deliveryNote->id,
                'delivery_uuid' => $deliveryNote->delivery_uuid,
                'delivery_date' => $deliveryNote->getRawOriginal('delivery_date'),
                'status' => $deliveryNote->status,
                'customer' => $deliveryNote->customer?->only(['customer_code', 'name']),
                'origin_address' => $deliveryNote->origin_address,
                'destination_address' => $deliveryNote->destination_address,
                'vehicle_details' => $deliveryNote->vehicle_details,
                'driver_name' => $deliveryNote->driver_name,
                'recipient_name' => $deliveryNote->recipient_name,
                'notes' => $deliveryNote->notes,
                'schedule' => $schedule->only([
                    'id', 'schedule_reference', 'scheduled_at', 'driver_name', 'route_description', 'quotation_id',
                ]) + [
                    'unit' => $schedule->fleetUnit?->only(['unit_code', 'license_plate']),
                    'quotation' => $schedule->quotation?->only(['quotation_uuid', 'title']),
                ],
            ],
        ]);
    }

    public function store(StoreDeliveryNoteRequest $request, DeliveryNoteService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $deliveryNote = $service->create($request->validated(), $actor, $request);

        return to_route('sales.delivery-notes.show', $deliveryNote)->with('status', 'Catatan pengiriman berhasil dibuat.');
    }

    public function storeOperational(StoreOperationalDeliveryNoteRequest $request, DeliveryNoteService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $deliveryNote = $service->createForOperationalSchedule($request->validated(), $actor, $request);

        return to_route('operational.delivery-notes.show', $deliveryNote)
            ->with('status', 'Surat Jalan Customer berhasil dicatat dari Schedule.');
    }

    /** @return array<string, mixed> */
    private function summary(DeliveryNote $note): array
    {
        return [
            'id' => $note->id,
            'delivery_uuid' => $note->delivery_uuid,
            'customer_purchase_order_id' => $note->customer_purchase_order_id,
            'external_po_number' => $note->purchaseOrder?->external_po_number,
            'customer' => $note->customer?->name,
            'delivery_date' => $note->getRawOriginal('delivery_date'),
            'destination_address' => $note->destination_address,
            'status' => $note->status,
            'created_by' => $note->creator?->name,
            'created_at' => $note->created_at,
        ];
    }

    /** @return array<string, mixed> */
    private function details(DeliveryNote $note): array
    {
        return $this->summary($note) + [
            'customer_id' => $note->customer_id,
            'created_by_id' => $note->created_by,
            'origin_address' => $note->origin_address,
            'vehicle_details' => $note->vehicle_details,
            'driver_name' => $note->driver_name,
            'recipient_name' => $note->recipient_name,
            'notes' => $note->notes,
            'customer_snapshot' => $note->customer_snapshot,
            'po_snapshot' => $note->po_snapshot,
            'delivery_snapshot' => $note->delivery_snapshot,
            'items' => $note->items->map(fn ($item) => [
                'id' => $item->id,
                'description' => $item->description,
                'quantity' => $item->quantity,
                'unit' => $item->unit,
                'item_snapshot' => $item->item_snapshot,
            ])->values(),
            'updated_at' => $note->updated_at,
        ];
    }

    /** @return array{name: string, address: ?string, email: ?string, phone: ?string, logoUrl: string} */
    private function companyDocumentProfile(): array
    {
        $profile = DB::table('company_profiles')->select(['name', 'address', 'email', 'phone', 'document_logo_path', 'version'])->find(1);
        abort_unless($profile instanceof \stdClass, 404);

        return [
            'name' => $profile->name,
            'address' => $profile->address,
            'email' => $profile->email,
            'phone' => $profile->phone,
            'logoUrl' => $this->documentLogoUrl($profile->document_logo_path, (int) $profile->version),
        ];
    }

    private function documentLogoUrl(?string $path, int $version): string
    {
        $fallback = asset('brand/trustindo-logo-v2.jpeg');
        if (! is_string($path)
            || ! str_starts_with($path, 'company/document-logos/')
            || str_contains($path, '..')
            || str_contains($path, '\\')
            || str_contains($path, "\0")) {
            return $fallback;
        }

        try {
            $disk = Storage::disk('public');
            if (! $disk->exists($path) || $disk->size($path) > 2 * 1024 * 1024) {
                return $fallback;
            }
            $image = @getimagesizefromstring($disk->get($path));
            if (! is_array($image) || ! in_array($image['mime'], ['image/png', 'image/jpeg', 'image/webp'], true)) {
                return $fallback;
            }

            return $disk->url($path).'?v='.rawurlencode((string) $version);
        } catch (\Throwable) {
            return $fallback;
        }
    }
}
