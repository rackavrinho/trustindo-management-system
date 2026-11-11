<?php

namespace App\Http\Requests\VendorPurchaseOrders;

use App\Models\VendorPurchaseOrder;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class StoreVendorPurchaseOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', VendorPurchaseOrder::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')],
            'vendor_quotation_id' => ['nullable', 'integer', Rule::exists('vendor_quotations', 'id')],
            'draft_date' => ['required', 'date_format:Y-m-d'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,3', 'max:999999999.999'],
            'items.*.unit' => ['required', 'string', 'max:30'],
            'items.*.unit_price' => ['required', 'numeric', 'gt:0', 'decimal:0,2', 'max:999999999999999999.99'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            foreach ($this->input('items', []) as $index => $item) {
                if (! is_array($item)) {
                    continue;
                }

                $line = DB::selectOne(
                    'select round(cast(? as numeric) * cast(? as numeric), 2) > 0 as positive',
                    [(string) $item['quantity'], (string) $item['unit_price']],
                );

                if (($line->positive ?? false) !== true && ($line->positive ?? null) !== 't') {
                    $validator->errors()->add("items.{$index}.unit_price", 'Subtotal item setelah pembulatan harus lebih dari nol.');
                }
            }
        });
    }
}
