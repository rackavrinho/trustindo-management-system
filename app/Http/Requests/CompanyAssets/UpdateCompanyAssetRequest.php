<?php

namespace App\Http\Requests\CompanyAssets;

use App\Models\CompanyAsset;
use App\Models\Employee;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateCompanyAssetRequest extends FormRequest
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
        return $this->user()?->can('update', $this->route('asset')) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        /** @var CompanyAsset $asset */
        $asset = $this->route('asset');

        return [
            'asset_number' => ['required', 'string', 'max:50', 'regex:/\A[A-Z0-9][A-Z0-9._\/-]*\z/', Rule::unique('company_assets', 'asset_number')->ignore($asset->getKey())],
            'name' => ['required', 'string', 'max:160'],
            'asset_type' => ['required', 'string', 'max:100'],
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $asset->department_id))],
            'location' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ];
    }

    /** @return list<Closure(Validator): void> */
    public function after(): array
    {
        /** @var CompanyAsset $asset */
        $asset = $this->route('asset');

        return [function (Validator $validator) use ($asset): void {
            $employeeId = $asset->custodian_employee_id;
            if ($employeeId && ! Employee::query()->whereKey($employeeId)->where('department_id', $this->integer('department_id'))->exists()) {
                $validator->errors()->add('department_id', 'Department barang harus sesuai dengan penanggung jawab saat ini. Ubah penanggung jawab melalui aksi khusus terlebih dahulu.');
            }
        }];
    }
}
