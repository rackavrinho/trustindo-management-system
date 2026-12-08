<?php

namespace App\Http\Requests\Trading;

use App\Models\TradingCalculation;
use App\Services\QuotationDepartmentOwnership;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTradingCalculationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', TradingCalculation::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $ownership = app(QuotationDepartmentOwnership::class);
        $recalculating = $this->route('tradingCalculation') !== null;
        $departmentRules = ! $ownership->enabled()
            ? ['nullable']
            : ($this->user()?->hasRole('admin') || $this->user()?->hasRole('super_admin')
                ? [...($recalculating ? ['sometimes'] : ['required']), 'integer', Rule::exists('departments', 'id')->where(fn ($query) => $query->where('is_active', true)->where('code', 'SALES'))]
                : ['prohibited']);

        return [
            'department_id' => $departmentRules,
            'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')],
            'transaction_name' => ['required', 'string', 'max:200'],
            'currency' => ['sometimes', Rule::in(['IDR'])],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.name' => ['required', 'string', 'max:200'],
            'items.*.description' => ['nullable', 'string', 'max:1000'],
            'items.*.quantity' => ['required', 'string', 'regex:/^\d{1,6}(\.\d{1,4})?$/', 'gt:0'],
            'items.*.unit' => ['required', 'string', 'max:40'],
            'items.*.capital_price' => ['required', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'additional_costs' => ['sometimes', 'array', 'max:100'],
            'additional_costs.*.code' => ['required', 'string', 'max:80'],
            'additional_costs.*.label' => ['required', 'string', 'max:160'],
            'additional_costs.*.amount' => ['required', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'additional_costs.*.quantity' => ['sometimes', 'string', 'regex:/^\d{1,6}(\.\d{1,4})?$/', 'gt:0'],
            'additional_costs.*.unit' => ['sometimes', 'nullable', 'string', 'max:40'],
        ];
    }
}
