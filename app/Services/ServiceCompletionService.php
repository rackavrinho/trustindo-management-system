<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerPurchaseOrder;
use App\Models\ServiceCompletionRecord;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ServiceCompletionService
{
    public function __construct(
        private readonly CustomerPurchaseOrderAuthorization $purchaseOrderAuthorization,
        private readonly CustomerAuthorization $customerAuthorization,
        private readonly AuditLogService $auditLogService,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(array $data, User $actor, ?Request $request = null): ServiceCompletionRecord
    {
        Gate::forUser($actor)->authorize('create', ServiceCompletionRecord::class);

        return DB::transaction(function () use ($data, $actor, $request): ServiceCompletionRecord {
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
                    'customer_id' => 'Customer pada catatan penyelesaian harus sama dengan Customer PO.',
                ]);
            }

            $serviceSnapshot = [
                'completion_date' => $data['completion_date'],
                'service_description' => $data['service_description'],
                'work_location' => $data['work_location'] ?? null,
                'recipient_name' => $data['recipient_name'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => 'recorded',
            ];

            $record = ServiceCompletionRecord::create([
                'completion_uuid' => (string) Str::uuid(),
                'customer_purchase_order_id' => $purchaseOrder->getKey(),
                'customer_id' => $customer->getKey(),
                'completion_date' => $data['completion_date'],
                'service_description' => $data['service_description'],
                'work_location' => $data['work_location'] ?? null,
                'recipient_name' => $data['recipient_name'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => 'recorded',
                'created_by' => $actor->getKey(),
                'customer_snapshot' => [
                    'customer_id' => $customer->getKey(),
                    'customer_code' => $customer->customer_code,
                    'name' => $customer->name,
                ],
                'po_snapshot' => [
                    'customer_purchase_order_id' => $purchaseOrder->getKey(),
                    'external_po_number' => $purchaseOrder->external_po_number,
                    'po_date' => $purchaseOrder->getRawOriginal('po_date'),
                    'currency' => $purchaseOrder->currency,
                    'order_amount' => $purchaseOrder->order_amount,
                ],
                'service_snapshot' => $serviceSnapshot,
            ]);

            $this->auditLogService->recordServiceCompletionCreated($record, $actor, $request);

            return $record;
        });
    }
}
