<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerPurchaseOrder;
use App\Models\DeliveryNote;
use App\Models\OperationalSchedule;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DeliveryNoteService
{
    public function __construct(
        private readonly CustomerPurchaseOrderAuthorization $purchaseOrderAuthorization,
        private readonly CustomerAuthorization $customerAuthorization,
        private readonly DeliveryNoteAuthorization $deliveryNoteAuthorization,
        private readonly AuditLogService $auditLogService,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(array $data, User $actor, ?Request $request = null): DeliveryNote
    {
        Gate::forUser($actor)->authorize('create', DeliveryNote::class);

        return DB::transaction(function () use ($data, $actor, $request): DeliveryNote {
            $purchaseOrder = CustomerPurchaseOrder::query()->whereKey((int) $data['customer_purchase_order_id'])->firstOrFail();
            if (! $this->purchaseOrderAuthorization->canView($actor, $purchaseOrder)) {
                abort(403);
            }

            $customer = Customer::query()->findOrFail((int) $data['customer_id']);
            if (! $this->customerAuthorization->canView($actor, $customer)) {
                abort(403);
            }
            if ((int) $purchaseOrder->customer_id !== (int) $customer->getKey()) {
                throw ValidationException::withMessages([
                    'customer_id' => 'Customer pada Surat Jalan harus sama dengan Customer PO.',
                ]);
            }

            $itemSnapshots = array_map(fn (array $item): array => [
                'description' => $item['description'],
                'quantity' => $item['quantity'],
                'unit' => $item['unit'],
            ], $data['items']);
            $deliverySnapshot = [
                'delivery_date' => $data['delivery_date'],
                'origin_address' => $data['origin_address'],
                'destination_address' => $data['destination_address'],
                'vehicle_details' => $data['vehicle_details'] ?? null,
                'driver_name' => $data['driver_name'] ?? null,
                'recipient_name' => $data['recipient_name'] ?? null,
                'notes' => $data['notes'] ?? null,
                'items' => $itemSnapshots,
                'status' => 'recorded',
            ];

            $deliveryNote = DeliveryNote::create([
                'delivery_uuid' => (string) Str::uuid(),
                'customer_purchase_order_id' => $purchaseOrder->getKey(),
                'customer_id' => $customer->getKey(),
                'delivery_date' => $data['delivery_date'],
                'origin_address' => $data['origin_address'],
                'destination_address' => $data['destination_address'],
                'vehicle_details' => $data['vehicle_details'] ?? null,
                'driver_name' => $data['driver_name'] ?? null,
                'recipient_name' => $data['recipient_name'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => 'recorded',
                'created_by' => $actor->getKey(),
                'customer_snapshot' => [
                    'customer_id' => $customer->getKey(),
                    'customer_code' => $customer->customer_code,
                    'name' => $customer->name,
                ],
                'po_snapshot' => $this->poSnapshot($purchaseOrder),
                'delivery_snapshot' => $deliverySnapshot,
            ]);

            foreach ($itemSnapshots as $item) {
                $deliveryNote->items()->create([
                    ...$item,
                    'item_snapshot' => $item,
                ]);
            }

            $this->auditLogService->recordDeliveryNoteCreated($deliveryNote, $actor, $request);

            return $deliveryNote->load('items');
        });
    }

    /** @param array<string, mixed> $data */
    public function createForOperationalSchedule(array $data, User $actor, ?Request $request = null): DeliveryNote
    {
        Gate::forUser($actor)->authorize('createOperational', DeliveryNote::class);

        return DB::transaction(function () use ($data, $actor, $request): DeliveryNote {
            $schedule = $this->deliveryNoteAuthorization
                ->visibleSchedulesForOperational($actor)
                ->whereKey((int) $data['operational_schedule_id'])
                ->lockForUpdate()
                ->first();

            if (! $schedule instanceof OperationalSchedule) {
                throw ValidationException::withMessages([
                    'operational_schedule_id' => 'Schedule tidak tersedia untuk referensi Surat Jalan ini.',
                ]);
            }

            $customer = Customer::query()->findOrFail((int) $data['customer_id']);
            if ((int) $schedule->customer_id !== (int) $customer->getKey()) {
                throw ValidationException::withMessages([
                    'customer_id' => 'Customer Surat Jalan harus sama dengan Customer pada Schedule.',
                ]);
            }

            $deliverySnapshot = [
                'delivery_date' => $data['delivery_date'],
                'origin_address' => $data['origin_address'],
                'destination_address' => $data['destination_address'],
                'vehicle_details' => $data['vehicle_details'] ?? null,
                'driver_name' => $data['driver_name'] ?? null,
                'recipient_name' => $data['recipient_name'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => 'recorded',
            ];

            $deliveryNote = DeliveryNote::query()->create([
                'delivery_uuid' => (string) Str::uuid(),
                'customer_purchase_order_id' => null,
                'operational_schedule_id' => $schedule->getKey(),
                'customer_id' => $customer->getKey(),
                'delivery_date' => $data['delivery_date'],
                'origin_address' => $data['origin_address'],
                'destination_address' => $data['destination_address'],
                'vehicle_details' => $data['vehicle_details'] ?? null,
                'driver_name' => $data['driver_name'] ?? null,
                'recipient_name' => $data['recipient_name'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => 'recorded',
                'created_by' => $actor->getKey(),
                'customer_snapshot' => [
                    'customer_id' => $customer->getKey(),
                    'customer_code' => $customer->customer_code,
                    'name' => $customer->name,
                ],
                'po_snapshot' => null,
                'delivery_snapshot' => $deliverySnapshot,
            ]);

            $this->auditLogService->recordDeliveryNoteCreated($deliveryNote, $actor, $request);

            return $deliveryNote->load('operationalSchedule');
        });
    }

    /** @return array<string, mixed> */
    private function poSnapshot(CustomerPurchaseOrder $purchaseOrder): array
    {
        return [
            'customer_purchase_order_id' => $purchaseOrder->getKey(),
            'external_po_number' => $purchaseOrder->external_po_number,
            'po_date' => $purchaseOrder->getRawOriginal('po_date'),
            'currency' => $purchaseOrder->currency,
            'order_amount' => $purchaseOrder->order_amount,
        ];
    }
}
