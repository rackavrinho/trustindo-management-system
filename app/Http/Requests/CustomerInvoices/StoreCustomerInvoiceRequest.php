<?php

namespace App\Http\Requests\CustomerInvoices;

use App\Models\CustomerInvoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCustomerInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', CustomerInvoice::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'customer_purchase_order_id' => ['required', 'integer', Rule::exists('customer_purchase_orders', 'id')],
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')],
            'draft_date' => ['required', 'date_format:Y-m-d'],
            'currency' => ['required', 'regex:/^[A-Z]{3}$/'],
        ];
    }
}
