<?php

namespace App\Http\Requests\Quotations;

use App\Models\Quotation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignHistoricalQuotationDepartmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $quotation = $this->route('quotation');

        return $quotation instanceof Quotation
            && ($this->user()?->can('assignHistoricalDepartment', $quotation) ?? false);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')->where(fn ($query) => $query->where('is_active', true)->where('code', 'SALES'))],
            'evidence_reference' => ['required', 'string', 'max:200'],
            'evidence_type' => ['required', 'in:source_calculation,external_document'],
            'manual_review_confirmed' => ['exclude_unless:evidence_type,external_document', 'accepted'],
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }
}
