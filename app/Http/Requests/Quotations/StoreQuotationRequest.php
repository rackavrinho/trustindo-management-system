<?php

namespace App\Http\Requests\Quotations;

use App\Models\Quotation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreQuotationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Quotation::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'source_type' => ['required', Rule::in(['trucking', 'trading'])],
            'source_id' => ['required', 'integer', 'min:1'],
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')],
            'title' => ['nullable', 'string', 'max:200'],
        ];
    }
}
