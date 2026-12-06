<?php

namespace App\Http\Requests\VendorGoodsReceipts;

use App\Models\VendorGoodsReceipt;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreVendorGoodsReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', VendorGoodsReceipt::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'vendor_purchase_order_id' => ['required', 'integer', Rule::exists('vendor_purchase_orders', 'id')],
            'department_id' => $this->user()?->can('assignDepartment', VendorGoodsReceipt::class)
                ? ['required', 'integer', Rule::exists('departments', 'id')->where(fn ($query) => $query->where('code', 'PURCHASING')->where('is_active', true))]
                : ['prohibited'],
            'recorded_date' => ['required', 'date_format:Y-m-d'],
            'source_reference' => ['nullable', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.vendor_purchase_order_item_id' => ['required', 'integer', 'distinct', Rule::exists('vendor_purchase_order_items', 'id')],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,3', 'max:999999999.999'],
        ];
    }
}
