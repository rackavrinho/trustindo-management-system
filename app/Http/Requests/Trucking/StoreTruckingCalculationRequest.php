<?php

namespace App\Http\Requests\Trucking;

use App\Models\TruckingCalculation;
use App\Services\QuotationDepartmentOwnership;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTruckingCalculationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', TruckingCalculation::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $ownership = app(QuotationDepartmentOwnership::class);
        $recalculating = $this->route('truckingCalculation') !== null;
        $departmentRules = ! $ownership->enabled()
            ? ['nullable']
            : ($this->user()?->hasRole('admin') || $this->user()?->hasRole('super_admin')
                ? [...($recalculating ? ['sometimes'] : ['required']), 'integer', Rule::exists('departments', 'id')->where(fn ($query) => $query->where('is_active', true)->where('code', 'SALES'))]
                : ['prohibited']);

        return [
            'department_id' => $departmentRules,
            'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')],
            'vehicle_unit' => ['required', 'string', 'max:80'],
            'pickup' => ['required', 'array'],
            'pickup.name' => ['required', 'string', 'max:200'],
            'pickup.address' => ['nullable', 'string', 'max:1000'],
            'destinations' => ['required', 'array', 'min:1', 'max:30'],
            'destinations.*.name' => ['required', 'string', 'max:200'],
            'destinations.*.address' => ['nullable', 'string', 'max:1000'],
            'destinations.*.distance_km' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'distance_km' => ['nullable', 'numeric', 'gt:0', 'max:100000'],
            'toll_cost' => ['nullable', 'string', 'regex:/^\d{1,16}(\.\d{1,2})?$/'],
            'operational_parameters' => ['sometimes', 'array'],
            'operational_parameters.*' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'operational_parameters.fuel_price_per_liter' => ['nullable', 'numeric', 'gt:0', 'max:100000000'],
            'operational_parameters.fuel_efficiency_km_per_liter' => ['nullable', 'numeric', 'gt:0', 'max:100000000'],
            'operational_parameters.working_hours' => ['nullable', 'numeric', 'gt:0', 'max:100000000'],
            'costs' => ['required', 'array', 'min:1', 'max:100'],
            'costs.*.code' => ['required', 'string', 'max:80'],
            'costs.*.label' => ['required', 'string', 'max:160'],
            'costs.*.amount' => ['required', 'string', 'regex:/^\d{1,14}(\.\d{1,2})?$/'],
            'costs.*.quantity' => ['sometimes', 'string', 'regex:/^\d{1,9}(\.\d{1,4})?$/', 'numeric', 'gt:0', 'max:100000000'],
            'costs.*.unit' => ['sometimes', 'string', 'max:40'],
            'currency' => ['sometimes', Rule::in(['IDR'])],
        ];
    }
}
