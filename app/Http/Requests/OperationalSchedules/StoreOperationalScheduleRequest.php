<?php

namespace App\Http\Requests\OperationalSchedules;

use App\Models\OperationalSchedule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOperationalScheduleRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['driver_name', 'route_description'] as $field) {
            $value = $this->input($field);
            if (is_string($value)) {
                $this->merge([$field => trim($value)]);
            }
        }
    }

    public function authorize(): bool
    {
        return $this->user()?->can('create', OperationalSchedule::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'scheduled_at' => ['required', 'string', 'date_format:Y-m-d\TH:i:s.v\Z'],
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')],
            'quotation_id' => ['nullable', 'integer', 'min:1'],
            'fleet_unit_id' => ['required', 'integer', Rule::exists('fleet_units', 'id')],
            'driver_name' => ['required', 'string', 'max:160'],
            'route_description' => ['required', 'string', 'max:2000'],
        ];
    }
}
