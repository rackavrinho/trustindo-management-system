<?php

namespace App\Http\Requests\CustomerPurchaseOrders;

use App\Models\CustomerPurchaseOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCustomerPurchaseOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', CustomerPurchaseOrder::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')],
            // Intentionally not globally unique; uniqueness/revision rules need client confirmation.
            'external_po_number' => ['required', 'string', 'max:120'],
            'po_date' => ['required', 'date_format:Y-m-d'],
            'received_at' => ['required', 'date'],
            'currency' => ['required', 'regex:/^[A-Z]{3}$/'],
            'order_amount' => ['required', 'string', 'regex:/^\d{1,16}(\.\d{1,2})?$/'],
            'quotation_ids' => ['sometimes', 'array', 'max:50'],
            'quotation_ids.*' => ['required', 'integer', 'distinct', Rule::exists('quotations', 'id')],
        ];
    }
}
