<?php

namespace App\Services;

use App\Models\TruckingCalculation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use InvalidArgumentException;

class TruckingCalculationService
{
    public function __construct(private readonly AuditLogService $auditLogService) {}

    /** @param array<string, mixed> $input */
    public function create(array $input, User $actor, ?Request $request = null, ?TruckingCalculation $source = null): TruckingCalculation
    {
        Gate::forUser($actor)->authorize('create', TruckingCalculation::class);

        return DB::transaction(function () use ($input, $actor, $request, $source): TruckingCalculation {
            if ($source !== null) {
                Gate::forUser($actor)->authorize('view', $source);
            }

            $markupPercent = $this->decimalToScaled((string) config('trucking.markup_percent', '50.0000'), 4);
            if ($markupPercent < 0 || $markupPercent > 100000000) {
                throw new InvalidArgumentException('Configured trucking markup is out of range.');
            }

            $costs = [];
            $totalCapitalCents = 0;
            foreach ($input['costs'] as $cost) {
                $amountCents = $this->decimalToScaled((string) $cost['amount'], 2);
                $quantity = (string) ($cost['quantity'] ?? '1');
                $lineCents = $this->multiplyScaled($amountCents, $this->decimalToScaled($quantity, 4), 4);
                $totalCapitalCents += $lineCents;
                $costs[] = [
                    'code' => $cost['code'],
                    'label' => $cost['label'],
                    'unit_amount' => $this->scaledToDecimal($amountCents, 2),
                    'quantity' => $quantity,
                    'unit' => $cost['unit'] ?? null,
                    'line_total' => $this->scaledToDecimal($lineCents, 2),
                ];
            }

            $tollCostCents = $this->decimalToScaled((string) ($input['toll_cost'] ?? '0.00'), 2);
            $hasTollLine = false;
            foreach ($input['costs'] as $cost) {
                if (strtolower((string) $cost['code']) === 'toll') {
                    $hasTollLine = true;
                    break;
                }
            }
            if ($tollCostCents > 0 && ! $hasTollLine) {
                $totalCapitalCents += $tollCostCents;
                $costs[] = [
                    'code' => 'toll',
                    'label' => 'Tol',
                    'unit_amount' => $this->scaledToDecimal($tollCostCents, 2),
                    'quantity' => '1',
                    'unit' => null,
                    'line_total' => $this->scaledToDecimal($tollCostCents, 2),
                ];
            }

            $markupAmountCents = $this->multiplyScaled($totalCapitalCents, $markupPercent, 6);
            $sellingPriceCents = $totalCapitalCents + $markupAmountCents;
            $inputSnapshot = $input;
            $inputSnapshot['toll_cost'] = $input['toll_cost'] ?? '0.00';
            $inputSnapshot['currency'] = $input['currency'] ?? 'IDR';
            $inputSnapshot['operational_parameters'] = $input['operational_parameters'] ?? [];
            $inputSnapshot['distance_km'] = $input['distance_km'] ?? null;
            $result = [
                'total_capital' => $this->scaledToDecimal($totalCapitalCents, 2),
                'markup_percent' => $this->scaledToDecimal($markupPercent, 4),
                'markup_amount' => $this->scaledToDecimal($markupAmountCents, 2),
                'selling_price' => $this->scaledToDecimal($sellingPriceCents, 2),
                'formula' => 'selling_price = total_capital + (total_capital * markup_percent / 100)',
                'markup_assumption' => 'Temporary business assumption; confirm with Sales/Finance.',
            ];

            $calculation = TruckingCalculation::create([
                'calculation_uuid' => (string) Str::uuid(),
                'customer_id' => $input['customer_id'] ?? null,
                'created_by' => $actor->getKey(),
                'recalculated_from_id' => $source?->getKey(),
                'status' => 'calculated',
                'currency' => $inputSnapshot['currency'],
                'vehicle_unit' => $input['vehicle_unit'],
                'input_snapshot' => $inputSnapshot,
                'cost_breakdown_snapshot' => ['items' => $costs, 'toll_cost' => $inputSnapshot['toll_cost']],
                'result_snapshot' => $result,
                'total_capital' => $result['total_capital'],
                'markup_percent' => $result['markup_percent'],
                'markup_amount' => $result['markup_amount'],
                'selling_price' => $result['selling_price'],
            ]);

            $this->auditLogService->recordTruckingCalculation($calculation, $actor, $source === null ? 'trucking_calculation.created' : 'trucking_calculation.recalculated', $request);

            return $calculation;
        });
    }

    /** Convert decimal string to integer at the requested scale using exact rounding. */
    private function decimalToScaled(string $value, int $scale): int
    {
        if (! preg_match('/^(\d+)(?:\.(\d+))?$/', $value, $matches)) {
            throw new InvalidArgumentException('Invalid decimal value.');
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
        return intdiv(($left * $right) + intdiv(10 ** $divisorScale, 2), 10 ** $divisorScale);
    }

    private function scaledToDecimal(int $value, int $scale): string
    {
        $factor = 10 ** $scale;

        return intdiv($value, $factor).'.'.str_pad((string) ($value % $factor), $scale, '0', STR_PAD_LEFT);
    }
}
