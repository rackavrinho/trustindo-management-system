<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerPurchaseOrder;
use App\Models\Quotation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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
                if ($quotation->status !== 'released') {
                    throw ValidationException::withMessages([
                        'quotation_ids' => 'Hanya Quotation berstatus released yang dapat direferensikan pada Customer PO.',
                    ]);
                }
                if ((int) $quotation->customer_id !== (int) $customer->getKey()) {
                    throw ValidationException::withMessages([
                        'quotation_ids' => 'Customer pada quotation harus sama dengan Customer PO.',
                    ]);
                }
            }

            $comparableQuotations = $quotations->filter(fn (Quotation $quotation): bool => $quotation->currency === $data['currency']);
            $differentQuotations = $comparableQuotations->filter(fn (Quotation $quotation): bool => $this->toCents((string) $quotation->getRawOriginal('total_amount')) !== $this->toCents((string) $data['order_amount']));
            $quotationAmountConfirmation = $this->quotationAmountConfirmationState($data, $comparableQuotations);
            $amountDifferenceConfirmed = false;
            if ($differentQuotations->isNotEmpty()) {
                if (! isset($data['quotation_amount_confirmation'])) {
                    throw ValidationException::withMessages([
                        'quotation_amount_confirmation' => 'Nominal PO berbeda dengan Quotation. Tinjau nominal dan konfirmasikan perbedaannya sebelum menyimpan.',
                    ]);
                }
                if ($data['quotation_amount_confirmation'] !== $quotationAmountConfirmation) {
                    throw ValidationException::withMessages([
                        'quotation_amount_confirmation' => 'Nominal PO atau data Quotation berubah. Tinjau kembali perbedaannya sebelum menyimpan.',
                    ]);
                }
                $amountDifferenceConfirmed = true;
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
                'quotation_amount_difference_confirmed' => $amountDifferenceConfirmed,
                'quotation_amount_confirmation' => $amountDifferenceConfirmed ? $quotationAmountConfirmation : null,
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
                        ? $this->formatCents($this->subtractCents(
                            $this->toCents((string) $purchaseOrder->order_amount),
                            $this->toCents((string) $quotation->getRawOriginal('total_amount')),
                        ))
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
                            'amount_difference_confirmed' => $amountDifferenceConfirmed
                                && $differentQuotations->contains('id', $quotation->getKey()),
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

    /** @param array<string, mixed> $data
     * @param  Collection<int, Quotation>  $quotations
     * @return array{order_amount: string, currency: string, quotations: list<array{id: int, currency: string, total_amount: string}>}
     */
    private function quotationAmountConfirmationState(array $data, $quotations): array
    {
        return [
            'order_amount' => (string) $data['order_amount'],
            'currency' => (string) $data['currency'],
            'quotations' => array_values($quotations->sortBy(fn (Quotation $quotation): int => (int) $quotation->getKey())
                ->map(fn (Quotation $quotation): array => [
                    'id' => (int) $quotation->getKey(),
                    'currency' => (string) $quotation->currency,
                    'total_amount' => (string) $quotation->getRawOriginal('total_amount'),
                ])->values()->all()),
        ];
    }

    private function toCents(string $amount): string
    {
        if (! preg_match('/^(\d{1,18})(?:\.(\d{1,2}))?$/', $amount, $matches)) {
            throw new \InvalidArgumentException('Amount exceeds the supported exact comparison range.');
        }

        $cents = ltrim($matches[1].str_pad($matches[2] ?? '', 2, '0'), '0');

        return $cents === '' ? '0' : $cents;
    }

    private function subtractCents(string $left, string $right): string
    {
        $comparison = $this->compareCents($left, $right);
        if ($comparison === 0) {
            return '0';
        }

        $negative = $comparison < 0;
        $larger = $negative ? $right : $left;
        $smaller = $negative ? $left : $right;
        $larger = strrev($larger);
        $smaller = strrev($smaller);
        $result = '';
        $borrow = 0;

        for ($index = 0, $length = strlen($larger); $index < $length; $index++) {
            $digit = ((int) $larger[$index]) - $borrow - (isset($smaller[$index]) ? (int) $smaller[$index] : 0);
            $borrow = $digit < 0 ? 1 : 0;
            $result .= (string) ($digit < 0 ? $digit + 10 : $digit);
        }

        $result = ltrim(strrev($result), '0') ?: '0';

        return $negative ? '-'.$result : $result;
    }

    private function compareCents(string $left, string $right): int
    {
        $left = ltrim($left, '0') ?: '0';
        $right = ltrim($right, '0') ?: '0';
        if (strlen($left) !== strlen($right)) {
            return strlen($left) <=> strlen($right);
        }

        return strcmp($left, $right) <=> 0;
    }

    private function formatCents(string $cents): string
    {
        $negative = str_starts_with($cents, '-');
        $absolute = $negative ? substr($cents, 1) : $cents;
        $padded = str_pad($absolute, 3, '0', STR_PAD_LEFT);
        $amount = substr($padded, 0, -2).'.'.substr($padded, -2);

        return $negative ? '-'.$amount : $amount;
    }
}
