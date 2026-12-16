<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\TruckingCalculation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class TruckingCalculationService
{
    public function __construct(private readonly AuditLogService $auditLogService, private readonly QuotationDepartmentOwnership $departmentOwnership) {}

    /** @param array<string, mixed> $input */
    public function create(array $input, User $actor, ?Request $request = null, ?TruckingCalculation $source = null): TruckingCalculation
    {
        Gate::forUser($actor)->authorize('create', TruckingCalculation::class);

        return DB::transaction(function () use ($input, $actor, $request, $source): TruckingCalculation {
            if ($source !== null) {
                $source = TruckingCalculation::query()->whereKey($source->getKey())->lockForUpdate()->firstOrFail();
                Gate::forUser($actor)->authorize('view', $source);
            }
            $departmentId = $this->departmentOwnership->resolveCalculationForCreate($actor, $input, $source);
            if (! $source instanceof TruckingCalculation && ! empty($input['customer_id'])) {
                Customer::query()->whereKey((int) $input['customer_id'])->lockForUpdate()->firstOrFail();
            }

            $markupPercent = $this->decimalToScaled((string) config('trucking.markup_percent', '50.0000'), 4);
            // NUMERIC(7,4) stores at most 999.9999 percent.
            if ($markupPercent < 0 || $markupPercent > 9999999) {
                throw new InvalidArgumentException('Configured trucking markup is out of range.');
            }

            $costs = [];
            $totalCapitalCents = 0;
            foreach ($input['costs'] as $index => $cost) {
                $amountCents = $this->decimalToScaled((string) $cost['amount'], 2, "costs.{$index}.amount");
                $quantity = (string) ($cost['quantity'] ?? '1');
                $lineCents = $this->multiplyScaled(
                    $amountCents,
                    $this->decimalToScaled($quantity, 4, "costs.{$index}.quantity"),
                    4,
                    "costs.{$index}.quantity",
                );
                $totalCapitalCents = $this->addScaled($totalCapitalCents, $lineCents, 'costs');
                $costs[] = [
                    'code' => $cost['code'],
                    'label' => $cost['label'],
                    'unit_amount' => $this->scaledToDecimal($amountCents, 2),
                    'quantity' => $quantity,
                    'unit' => $cost['unit'] ?? null,
                    'line_total' => $this->scaledToDecimal($lineCents, 2),
                ];
            }

            $tollCostCents = $this->decimalToScaled((string) ($input['toll_cost'] ?? '0.00'), 2, 'toll_cost');
            $hasTollLine = false;
            foreach ($input['costs'] as $cost) {
                if (strtolower((string) $cost['code']) === 'toll') {
                    $hasTollLine = true;
                    break;
                }
            }
            if ($tollCostCents > 0 && ! $hasTollLine) {
                $totalCapitalCents = $this->addScaled($totalCapitalCents, $tollCostCents, 'toll_cost');
                $costs[] = [
                    'code' => 'toll',
                    'label' => 'Tol',
                    'unit_amount' => $this->scaledToDecimal($tollCostCents, 2),
                    'quantity' => '1',
                    'unit' => null,
                    'line_total' => $this->scaledToDecimal($tollCostCents, 2),
                ];
            }

            $markupAmountCents = $this->multiplyScaled($totalCapitalCents, $markupPercent, 6, 'costs');
            $sellingPriceCents = $this->addScaled($totalCapitalCents, $markupAmountCents, 'costs');
            if ($totalCapitalCents <= 0) {
                throw ValidationException::withMessages([
                    'costs' => 'Total modal harus lebih besar dari nol.',
                ]);
            }
            if ($sellingPriceCents <= 0) {
                throw ValidationException::withMessages([
                    'costs' => 'Harga jual setelah pembulatan harus lebih besar dari nol.',
                ]);
            }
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

            $attributes = [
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
            ];
            if ($this->departmentOwnership->enabled()) {
                $attributes['department_id'] = $departmentId;
            }
            $calculation = TruckingCalculation::create($attributes);

            $this->auditLogService->recordTruckingCalculation($calculation, $actor, $source === null ? 'trucking_calculation.created' : 'trucking_calculation.recalculated', $request);

            return $calculation;
        });
    }

    /** Convert decimal string to integer at the requested scale using exact rounding. */
    private function decimalToScaled(string $value, int $scale, ?string $attribute = null): int
    {
        if (! preg_match('/^(\d+)(?:\.(\d+))?$/', $value, $matches)) {
            throw new InvalidArgumentException('Invalid decimal value.');
        }

        $fraction = $matches[2] ?? '';
        $factor = 10 ** $scale;
        $wholeDigits = ltrim($matches[1], '0') ?: '0';
        $maxWholeDigits = (string) intdiv(PHP_INT_MAX, $factor);
        if (strlen($wholeDigits) > strlen($maxWholeDigits)
            || (strlen($wholeDigits) === strlen($maxWholeDigits) && strcmp($wholeDigits, $maxWholeDigits) > 0)) {
            $this->rejectRange($attribute, 'Nilai melebihi batas perhitungan presisi yang didukung.');
        }

        $whole = (int) $wholeDigits * $factor;
        $kept = substr(str_pad($fraction, $scale, '0'), 0, $scale);
        $fractional = (int) ($kept === '' ? '0' : $kept);
        if ($whole > PHP_INT_MAX - $fractional) {
            $this->rejectRange($attribute, 'Nilai melebihi batas perhitungan presisi yang didukung.');
        }
        $result = $whole + $fractional;
        if (strlen($fraction) > $scale && isset($fraction[$scale]) && (int) $fraction[$scale] >= 5) {
            if ($result === PHP_INT_MAX) {
                $this->rejectRange($attribute, 'Nilai melebihi batas perhitungan presisi yang didukung.');
            }
            $result++;
        }

        return $result;
    }

    private function multiplyScaled(int $left, int $right, int $divisorScale, string $attribute): int
    {
        $rounding = intdiv(10 ** $divisorScale, 2);
        if ($right !== 0 && $left > intdiv(PHP_INT_MAX - $rounding, $right)) {
            $this->rejectRange($attribute, 'Kombinasi nominal dan kuantitas melampaui batas perhitungan presisi yang didukung.');
        }

        return intdiv(($left * $right) + $rounding, 10 ** $divisorScale);
    }

    private function addScaled(int $left, int $right, string $attribute): int
    {
        if ($right > 0 && $left > PHP_INT_MAX - $right) {
            $this->rejectRange($attribute, 'Total melampaui batas perhitungan presisi yang didukung.');
        }

        return $left + $right;
    }

    private function rejectRange(?string $attribute, string $message): never
    {
        if ($attribute === null) {
            throw new InvalidArgumentException($message);
        }

        throw ValidationException::withMessages([$attribute => $message]);
    }

    private function scaledToDecimal(int $value, int $scale): string
    {
        $factor = 10 ** $scale;

        return intdiv($value, $factor).'.'.str_pad((string) ($value % $factor), $scale, '0', STR_PAD_LEFT);
    }
}
