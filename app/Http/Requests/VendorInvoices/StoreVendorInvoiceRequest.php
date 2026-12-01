<?php

namespace App\Http\Requests\VendorInvoices;

use App\Models\VendorInvoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreVendorInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ($this->user()?->can('create', VendorInvoice::class) ?? false)
            || ($this->is('purchasing/vendor-invoices') && ($this->user()?->can('createPurchasingVendorInvoice') ?? false));
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $supplierIdRules = $this->is('purchasing/vendor-invoices')
            ? ['required', 'integer', 'min:1']
            : ['sometimes', 'nullable', 'integer', 'min:1'];
        $vendorNameRules = $this->is('purchasing/vendor-invoices')
            ? ['sometimes', 'nullable', 'string', 'max:200']
            : ['required', 'string', 'max:200'];

        return [
            'supplier_id' => $supplierIdRules,
            'vendor_name' => $vendorNameRules,
            'vendor_invoice_number' => ['required', 'string', 'max:120'],
            'invoice_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'string', 'regex:/^(?:0|[1-9]\d{0,17})(?:\.\d{1,2})?$/'],
            'currency' => ['required', 'string', 'regex:/^[A-Z]{3}$/'],
            'description' => ['nullable', 'string', 'max:4000'],
            'vendor_purchase_order_ids' => ['sometimes', 'array', 'max:20'],
            'vendor_purchase_order_ids.*' => ['required', 'integer', 'distinct'],
            'goods_receipt_ids' => ['sometimes', 'array', 'max:20'],
            'goods_receipt_ids.*' => ['required', 'integer', 'distinct'],
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $amount = $this->input('amount');
            if (is_string($amount)
                && preg_match('/^(?:0|[1-9]\d{0,17})(?:\.\d{1,2})?$/', $amount) === 1
                && ltrim(str_replace('.', '', $amount), '0') === '') {
                $validator->errors()->add('amount', 'Nominal harus lebih besar dari nol.');
            }
        }];
    }
}
