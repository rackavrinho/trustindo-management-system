<?php

namespace App\Http\Requests\CustomerInvoices;

use App\Models\CustomerInvoice;
use App\Services\OperationalReconciliationAuthorization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCustomerInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null || ! $user->can('create', CustomerInvoice::class)) {
            return false;
        }

        return ! $this->exists('operational_reconciliation_ids')
            || app(OperationalReconciliationAuthorization::class)->canReferenceInInvoice($user);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'customer_purchase_order_id' => ['required', 'integer', Rule::exists('customer_purchase_orders', 'id')],
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')],
            'draft_date' => ['required', 'date_format:Y-m-d'],
            'currency' => ['required', 'regex:/^[A-Z]{3}$/'],
            'operational_reconciliation_ids' => ['sometimes', 'array', 'max:100'],
            'operational_reconciliation_ids.*' => ['required', 'integer', 'distinct', Rule::exists('operational_reconciliations', 'id')],
        ];
    }
}
