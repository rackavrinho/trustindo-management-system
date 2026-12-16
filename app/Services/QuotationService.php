<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Quotation;
use App\Models\TradingCalculation;
use App\Models\TruckingCalculation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class QuotationService
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly TruckingCalculationAuthorization $truckingAuthorization,
        private readonly TradingCalculationAuthorization $tradingAuthorization,
        private readonly QuotationDepartmentOwnership $departmentOwnership,
    ) {}

    /** @param array<string, mixed> $data */
    public function createDraft(array $data, User $actor, ?Request $request = null): Quotation
    {
        Gate::forUser($actor)->authorize('create', Quotation::class);

        return DB::transaction(function () use ($data, $actor, $request): Quotation {
            $sourceType = $data['source_type'];
            if ($sourceType === 'trucking') {
                $source = TruckingCalculation::query()->whereKey((int) $data['source_id'])->lockForUpdate()->firstOrFail();
                if (! $this->truckingAuthorization->canView($actor, $source)) {
                    abort(403);
                }
                if (! $source->hasPositiveCalculatedValues()) {
                    throw ValidationException::withMessages([
                        'source_id' => 'Kalkulasi Trucking harus memiliki total modal dan harga jual yang valid dan lebih besar dari nol.',
                    ]);
                }
                $sourceCustomerId = $source->customer_id;
                $sourceSnapshot = [
                    'type' => 'trucking',
                    'calculation_uuid' => $source->calculation_uuid,
                    'calculation_id' => $source->getKey(),
                    'input_snapshot' => $source->input_snapshot,
                    'cost_breakdown_snapshot' => $source->cost_breakdown_snapshot,
                    'result_snapshot' => $source->result_snapshot,
                ];
                $priceSnapshot = [
                    'total_capital' => $source->total_capital,
                    'markup_percent' => $source->markup_percent,
                    'markup_amount' => $source->markup_amount,
                    'total_amount' => $source->selling_price,
                ];
                $currency = $source->currency;
                $truckingCalculationId = $source->getKey();
                $tradingCalculationId = null;
            } else {
                $source = TradingCalculation::query()->whereKey((int) $data['source_id'])->lockForUpdate()->firstOrFail();
                if (! $this->tradingAuthorization->canView($actor, $source)) {
                    abort(403);
                }
                $sourceCustomerId = $source->customer_id;
                $sourceSnapshot = [
                    'type' => 'trading',
                    'calculation_uuid' => $source->calculation_uuid,
                    'calculation_id' => $source->getKey(),
                    'transaction_name' => $source->transaction_name,
                    'input_snapshot' => $source->input_snapshot,
                    'items_snapshot' => $source->items_snapshot,
                    'costs_snapshot' => $source->costs_snapshot,
                    'result_snapshot' => $source->result_snapshot,
                ];
                $priceSnapshot = [
                    'total_capital' => $source->total_capital,
                    'markup_percent' => $source->markup_percent,
                    'markup_amount' => $source->markup_amount,
                    'total_amount' => $source->selling_price,
                ];
                $currency = $source->currency;
                $truckingCalculationId = null;
                $tradingCalculationId = $source->getKey();
            }

            if ($sourceCustomerId === null || (int) $data['customer_id'] !== $sourceCustomerId) {
                throw ValidationException::withMessages([
                    'customer_id' => 'Customer quotation harus sama dengan customer pada kalkulasi sumber.',
                ]);
            }

            $departmentId = $this->departmentOwnership->resolveForCreate($actor, $data, $source);

            $customer = Customer::query()->findOrFail($sourceCustomerId);
            $attributes = [
                'quotation_uuid' => (string) Str::uuid(),
                'customer_id' => $customer->getKey(),
                'trucking_calculation_id' => $truckingCalculationId,
                'trading_calculation_id' => $tradingCalculationId,
                'created_by' => $actor->getKey(),
                'status' => 'draft',
                'currency' => $currency,
                'title' => $data['title'] ?? null,
                'customer_snapshot' => [
                    'customer_id' => $customer->getKey(),
                    'customer_code' => $customer->customer_code,
                    'name' => $customer->name,
                ],
                'source_snapshot' => $sourceSnapshot,
                'price_snapshot' => $priceSnapshot,
                'total_amount' => $priceSnapshot['total_amount'],
            ];
            if ($this->departmentOwnership->enabled()) {
                $attributes['department_id'] = $departmentId;
            }
            $quotation = Quotation::create($attributes);

            $this->auditLogService->recordQuotationCreated($quotation, $actor, $request);

            return $quotation;
        });
    }
}
