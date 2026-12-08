<?php

namespace App\Http\Requests\CompanyAssets;

use App\Models\CompanyAsset;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignCompanyAssetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('assign', $this->route('asset')) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        /** @var CompanyAsset $asset */
        $asset = $this->route('asset');

        return [
            'custodian_employee_id' => ['present', 'nullable', 'integer', Rule::exists('employees', 'id')->where('employment_status', 'active')->where('department_id', $asset->department_id)],
        ];
    }
}
