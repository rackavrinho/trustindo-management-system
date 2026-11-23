<?php

namespace App\Http\Requests\FleetUnits;

use App\Models\FleetUnit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFleetUnitRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'unit_code' => $this->normalizeCode($this->input('unit_code')),
            'license_plate' => $this->normalizePlate($this->input('license_plate')),
            'unit_name' => is_string($this->input('unit_name')) ? trim($this->input('unit_name')) : $this->input('unit_name'),
        ]);
    }

    public function authorize(): bool
    {
        return $this->user()?->can('create', FleetUnit::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'unit_code' => [
                'required', 'string', 'max:40', 'regex:/\A[A-Z0-9][A-Z0-9._\/-]*\z/',
                Rule::unique('fleet_units', 'unit_code'),
            ],
            'license_plate' => [
                'required', 'string', 'max:20', 'regex:/\A[A-Z0-9][A-Z0-9 -]*\z/',
                Rule::unique('fleet_units', 'license_plate'),
            ],
            'unit_name' => ['nullable', 'string', 'max:120'],
        ];
    }

    private function normalizeCode(mixed $value): mixed
    {
        if (! is_string($value) || preg_match('/\A[\x00-\x7F]*\z/', $value) !== 1) {
            return $value;
        }

        return strtoupper(trim($value));
    }

    private function normalizePlate(mixed $value): mixed
    {
        if (! is_string($value) || preg_match('/\A[\x00-\x7F]*\z/', $value) !== 1) {
            return $value;
        }

        return strtoupper((string) preg_replace('/\s+/', ' ', trim($value)));
    }
}
