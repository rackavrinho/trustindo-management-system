<?php

namespace App\Services;

use App\Models\TradingCalculation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use InvalidArgumentException;

class TradingCalculationService
{
    public function __construct(private readonly AuditLogService $auditLogService) {}

    /** @param array<string, mixed> $input */
    public function create(array $input, User $actor, ?Request $request = null, ?TradingCalculation $source = null): TradingCalculation
    {
        Gate::forUser($actor)->authorize('create', TradingCalculation::class);

        return DB::transaction(function () use ($input, $actor, $request, $source): TradingCalculation {
            if ($source !== null) {
                Gate::forUser($actor)->authorize('view', $source);
            }

            $markupScaled = $this->decimalToScaled((string) config('trading.markup_percent', '25.0000'), 4);
            if ($markupScaled < 0 || $markupScaled > 100000000) {
                throw new InvalidArgumentException('Configured trading markup is out of range.');
            }

            $items = [];
            $itemCapitalCents = 0;
            $totalCapitalCents = 0;
            foreach ($input['items'] as $item) {
                $quantityScaled = $this->decimalToScaled((string) $item['quantity'], 4);
                $unitPriceCents = $this->decimalToScaled((string) $item['capital_price'], 2);
                $lineTotalCents = $this->multiplyScaled($unitPriceCents, $quantityScaled, 4);
                $totalCapitalCents = $this->addScaled($totalCapitalCents, $lineTotalCents);
                $itemCapitalCents = $this->addScaled($itemCapitalCents, $lineTotalCents);
                $items[] = [
                    'name' => $item['name'],
                    'description' => $item['description'] ?? null,
                    'quantity' => $this->scaledToDecimal($quantityScaled, 4),
                    'unit' => $item['unit'],
                    'capital_price' => $this->scaledToDecimal($unitPriceCents, 2),
                    'line_total' => $this->scaledToDecimal($lineTotalCents, 2),
                ];
            }

            $costs = [];
            $additionalCostsCents = 0;
            foreach ($input['additional_costs'] ?? [] as $cost) {
                $quantityScaled = $this->decimalToScaled((string) ($cost['quantity'] ?? '1'), 4);
                $unitAmountCents = $this->decimalToScaled((string) $cost['amount'], 2);
                $lineTotalCents = $this->multiplyScaled($unitAmountCents, $quantityScaled, 4);
                $totalCapitalCents = $this->addScaled($totalCapitalCents, $lineTotalCents);
                $additionalCostsCents = $this->addScaled($additionalCostsCents, $lineTotalCents);
                $costs[] = [
                    'code' => $cost['code'],
                    'label' => $cost['label'],
                    'quantity' => $this->scaledToDecimal($quantityScaled, 4),
                    'unit' => $cost['unit'] ?? null,
                    'unit_amount' => $this->scaledToDecimal($unitAmountCents, 2),
                    'line_total' => $this->scaledToDecimal($lineTotalCents, 2),
                ];
            }

            $markupAmountCents = $this->multiplyScaled($totalCapitalCents, $markupScaled, 6);
            $sellingPriceCents = $this->addScaled($totalCapitalCents, $markupAmountCents);
            $currency = $input['currency'] ?? 'IDR';
            $status = $source !== null ? $source->status : 'draft';
            $inputSnapshot = [
                'customer_id' => $input['customer_id'] ?? null,
                'transaction_name' => $input['transaction_name'],
                'currency' => $currency,
                'items' => $input['items'],
                'additional_costs' => $input['additional_costs'] ?? [],
            ];
            $result = [
                'total_item_capital' => $this->scaledToDecimal($itemCapitalCents, 2),
                'total_additional_costs' => $this->scaledToDecimal($additionalCostsCents, 2),
                'total_capital' => $this->scaledToDecimal($totalCapitalCents, 2),
                'markup_percent' => $this->scaledToDecimal($markupScaled, 4),
                'markup_amount' => $this->scaledToDecimal($markupAmountCents, 2),
                'selling_price' => $this->scaledToDecimal($sellingPriceCents, 2),
                'formula' => 'selling_price = total_capital + (total_capital * markup_percent / 100)',
                'markup_assumption' => 'Temporary business assumption; confirm with Sales/Finance.',
                'approval_status' => $status,
            ];

            $calculation = TradingCalculation::create([
                'calculation_uuid' => (string) Str::uuid(),
                'customer_id' => $input['customer_id'] ?? null,
                'created_by' => $actor->getKey(),
                'recalculated_from_id' => $source?->getKey(),
                'transaction_name' => $input['transaction_name'],
                'status' => $status,
                'currency' => $currency,
                'input_snapshot' => $inputSnapshot,
                'items_snapshot' => ['items' => $items],
                'costs_snapshot' => ['additional_costs' => $costs],
                'result_snapshot' => $result,
                'total_capital' => $result['total_capital'],
                'markup_percent' => $result['markup_percent'],
                'markup_amount' => $result['markup_amount'],
                'selling_price' => $result['selling_price'],
            ]);

            $this->auditLogService->recordTradingCalculation(
                $calculation,
                $actor,
                $source === null ? 'trading_calculation.created' : 'trading_calculation.recalculated',
                $request
            );

            return $calculation;
        });
    }

    private function decimalToScaled(string $value, int $scale): int
    {
        if (! preg_match('/^(\d+)(?:\.(\d+))?$/', $value, $matches)) {
            throw new InvalidArgumentException('Invalid decimal value.');
        }

        if (strlen($matches[1]) > 14) {
            throw new InvalidArgumentException('Trading decimal exceeds the supported precise arithmetic range.');
        }

        $fraction = $matches[2] ?? '';
        $factor = 10 ** $scale;
        $whole = (int) $matches[1] * $factor;
        $kept = substr(str_pad($fraction, $scale, '0'), 0, $scale);
        $result = $whole + (int) ($kept === '' ? '0' : $kept);
        if (strlen($fraction) > $scale && isset($fraction[$scale]) && (int) $fraction[$scale] >= 5) {
            $result++;
        }

        return $result;
    }

    private function multiplyScaled(int $left, int $right, int $divisorScale): int
    {
        $rounding = intdiv(10 ** $divisorScale, 2);
        if ($right !== 0 && $left > intdiv(PHP_INT_MAX - $rounding, $right)) {
            throw new InvalidArgumentException('Trading amount exceeds the supported precise arithmetic range.');
        }

        return intdiv(($left * $right) + $rounding, 10 ** $divisorScale);
    }

    private function addScaled(int $left, int $right): int
    {
        if ($right > 0 && $left > PHP_INT_MAX - $right) {
            throw new InvalidArgumentException('Trading total exceeds the supported precise arithmetic range.');
        }

        return $left + $right;
    }

    private function scaledToDecimal(int $value, int $scale): string
    {
        $factor = 10 ** $scale;

        return intdiv($value, $factor).'.'.str_pad((string) ($value % $factor), $scale, '0', STR_PAD_LEFT);
    }
}
