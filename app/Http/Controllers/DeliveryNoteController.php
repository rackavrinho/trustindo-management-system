<?php

namespace App\Http\Controllers;

use App\Http\Requests\DeliveryNotes\StoreDeliveryNoteRequest;
use App\Models\CustomerPurchaseOrder;
use App\Models\DeliveryNote;
use App\Models\User;
use App\Services\CustomerPurchaseOrderAuthorization;
use App\Services\DeliveryNoteAuthorization;
use App\Services\DeliveryNoteService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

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
            'today' => now()->toDateString(),
        ]);
    }

    public function show(DeliveryNote $deliveryNote): Response
    {
        Gate::authorize('view', $deliveryNote);

        return Inertia::render('sales/delivery-notes/show', [
            'deliveryNote' => $this->details($deliveryNote->load([
                'customer:id,name,customer_code',
                'purchaseOrder:id,external_po_number,po_date,currency,order_amount',
                'creator:id,name',
                'items',
            ])),
        ]);
    }

    public function store(StoreDeliveryNoteRequest $request, DeliveryNoteService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $deliveryNote = $service->create($request->validated(), $actor, $request);

        return to_route('sales.delivery-notes.show', $deliveryNote)->with('status', 'Catatan pengiriman berhasil dibuat.');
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
}
