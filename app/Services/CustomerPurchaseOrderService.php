<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerPurchaseOrder;
use App\Models\Quotation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CustomerPurchaseOrderService
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly QuotationAuthorization $quotationAuthorization,
        private readonly CustomerAuthorization $customerAuthorization,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(array $data, User $actor, ?Request $request = null): CustomerPurchaseOrder
    {
        Gate::forUser($actor)->authorize('create', CustomerPurchaseOrder::class);

        return DB::transaction(function () use ($data, $actor, $request): CustomerPurchaseOrder {
            $customer = Customer::query()->whereKey((int) $data['customer_id'])->lockForUpdate()->firstOrFail();
            if (! $this->customerAuthorization->canView($actor, $customer)) {
                abort(403);
            }
            $quotationIds = array_map('intval', $data['quotation_ids'] ?? []);
            $quotations = $quotationIds === []
                ? collect()
                : Quotation::query()->whereIn('id', $quotationIds)->orderBy('id')->lockForUpdate()->get();

            if ($quotations->count() !== count($quotationIds)) {
                throw ValidationException::withMessages(['quotation_ids' => 'Satu atau lebih quotation tidak ditemukan.']);
            }

            foreach ($quotations as $quotation) {
                if (! $this->quotationAuthorization->canReferenceInCustomerPurchaseOrder($actor, $quotation)) {
                    abort(403);
                }
                if ((int) $quotation->customer_id !== (int) $customer->getKey()) {
                    throw ValidationException::withMessages([
                        'quotation_ids' => 'Customer pada quotation harus sama dengan Customer PO.',
                    ]);
                }
            }

            $receivedAt = now()->parse($data['received_at']);
            $poSnapshot = [
                'external_po_number' => $data['external_po_number'],
                'po_date' => $data['po_date'],
                'received_at' => $receivedAt->toISOString(),
                'currency' => $data['currency'],
                'order_amount' => $data['order_amount'],
                'status' => 'recorded',
                'quotation_status_at_recording' => $quotations->mapWithKeys(fn (Quotation $quotation): array => [
                    (string) $quotation->getKey() => $quotation->status,
                ])->all(),
                'quotation_sent_confirmed' => false,
            ];

            $purchaseOrder = CustomerPurchaseOrder::create([
                'customer_id' => $customer->getKey(),
                'external_po_number' => $data['external_po_number'],
                'po_date' => $data['po_date'],
                'received_at' => $receivedAt,
                'currency' => $data['currency'],
                'order_amount' => $data['order_amount'],
                'status' => 'recorded',
                'received_by' => $actor->getKey(),
                'customer_snapshot' => [
                    'customer_id' => $customer->getKey(),
                    'customer_code' => $customer->customer_code,
                    'name' => $customer->name,
                ],
                'po_snapshot' => $poSnapshot,
            ]);

            if ($quotations->isNotEmpty()) {
                $singleComparableQuotation = $quotations->count() === 1
                    && $quotations->first()->currency === $purchaseOrder->currency;

                $pivotRows = [];
                foreach ($quotations as $quotation) {
                    $difference = $singleComparableQuotation
                        ? $this->formatCents($this->toCents((string) $purchaseOrder->order_amount) - $this->toCents((string) $quotation->total_amount))
                        : null;
                    $pivotRows[$quotation->getKey()] = [
                        'quotation_snapshot' => [
                            'quotation_id' => $quotation->getKey(),
                            'quotation_uuid' => $quotation->quotation_uuid,
                            'status_at_recording' => $quotation->status,
                            'currency' => $quotation->currency,
                            'total_amount' => $quotation->total_amount,
                            'currency_matches' => $quotation->currency === $purchaseOrder->currency,
                            'sent_status_confirmed' => false,
                        ],
                        'amount_difference' => $difference,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }

                $purchaseOrder->quotations()->attach($pivotRows);
            }

            $this->auditLogService->recordCustomerPurchaseOrderCreated($purchaseOrder, $actor, $request);

            return $purchaseOrder;
        });
    }

    private function toCents(string $amount): int
    {
        if (! preg_match('/^(\d{1,16})(?:\.(\d{1,2}))?$/', $amount, $matches)) {
            throw new \InvalidArgumentException('Amount exceeds the supported exact comparison range.');
        }

        return ((int) $matches[1] * 100) + (int) str_pad($matches[2] ?? '', 2, '0');
    }

    private function formatCents(int $cents): string
    {
        $absolute = abs($cents);
        $amount = intdiv($absolute, 100).'.'.str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);

        return $cents < 0 ? '-'.$amount : $amount;
    }
}
