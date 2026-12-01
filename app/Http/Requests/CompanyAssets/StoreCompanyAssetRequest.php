<?php

namespace App\Http\Requests\CompanyAssets;

use App\Models\CompanyAsset;
use App\Models\Employee;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreCompanyAssetRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $values = [];
        foreach (['asset_number', 'name', 'asset_type', 'location', 'notes'] as $field) {
            $value = $this->input($field);
            if (is_string($value)) {
                $values[$field] = trim($value);
            }
        }
        if (isset($values['asset_number'])) {
            $values['asset_number'] = strtoupper($values['asset_number']);
        }
        $this->merge($values);
    }

    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && $user->can('create', CompanyAsset::class)
            && (! $this->filled('custodian_employee_id') || $user->can('assignAny', CompanyAsset::class));
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'submission_token' => ['required', 'uuid', Rule::unique('company_assets', 'submission_token')],
            'asset_number' => ['required', 'string', 'max:50', 'regex:/\A[A-Z0-9][A-Z0-9._\/-]*\z/', Rule::unique('company_assets', 'asset_number')],
            'name' => ['required', 'string', 'max:160'],
            'asset_type' => ['required', 'string', 'max:100'],
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')->where('is_active', true)],
            'custodian_employee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')->where('employment_status', 'active')],
            'location' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ];
    }

    /** @return list<Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $employeeId = $this->integer('custodian_employee_id');
            if ($employeeId && ! Employee::query()->whereKey($employeeId)->where('department_id', $this->integer('department_id'))->exists()) {
                $validator->errors()->add('custodian_employee_id', 'Penanggung jawab harus berasal dari Department barang.');
            }
        }];
    }
}
