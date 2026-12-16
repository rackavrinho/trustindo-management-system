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
            'quotation_amount_confirmation' => ['sometimes', 'nullable', 'array:order_amount,currency,quotations'],
            'quotation_amount_confirmation.order_amount' => ['required_with:quotation_amount_confirmation', 'string', 'regex:/^\d{1,16}(\.\d{1,2})?$/'],
            'quotation_amount_confirmation.currency' => ['required_with:quotation_amount_confirmation', 'regex:/^[A-Z]{3}$/'],
            'quotation_amount_confirmation.quotations' => ['required_with:quotation_amount_confirmation', 'array', 'max:50'],
            'quotation_amount_confirmation.quotations.*' => ['required', 'array:id,currency,total_amount'],
            'quotation_amount_confirmation.quotations.*.id' => ['required', 'integer', 'distinct'],
            'quotation_amount_confirmation.quotations.*.currency' => ['required', 'regex:/^[A-Z]{3}$/'],
            'quotation_amount_confirmation.quotations.*.total_amount' => ['required', 'string', 'regex:/^\d{1,18}(\.\d{1,2})?$/'],
        ];
    }
}
