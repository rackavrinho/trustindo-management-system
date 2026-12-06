<?php

namespace App\Http\Requests\VendorQuotations;

use App\Models\User;
use App\Models\VendorQuotation;
use App\Services\VendorQuotationAuthorization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreVendorQuotationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', VendorQuotation::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $actor = $this->user();
        $departmentAssignmentRequired = $actor instanceof User
            && app(VendorQuotationAuthorization::class)->requiresExplicitDepartment($actor);

        return [
            'department_id' => $departmentAssignmentRequired
                ? ['required', 'integer', Rule::exists('departments', 'id')->where(fn ($query) => $query->where('code', 'PURCHASING')->where('is_active', true))]
                : ['prohibited'],
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'vendor_reference_number' => ['nullable', 'string', 'max:120'],
            'quotation_date' => ['required', 'date_format:Y-m-d'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2', 'max:999999999999999999.99'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
