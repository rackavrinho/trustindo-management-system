<?php

namespace App\Http\Requests\DeliveryNotes;

use App\Models\DeliveryNote;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDeliveryNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', DeliveryNote::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'customer_purchase_order_id' => ['required', 'integer', Rule::exists('customer_purchase_orders', 'id')],
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')],
            'delivery_date' => ['required', 'date_format:Y-m-d'],
            'origin_address' => ['required', 'string', 'max:2000'],
            'destination_address' => ['required', 'string', 'max:2000'],
            'vehicle_details' => ['nullable', 'string', 'max:160'],
            'driver_name' => ['nullable', 'string', 'max:160'],
            'recipient_name' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:4000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.description' => ['required', 'string', 'max:240'],
            'items.*.quantity' => ['required', 'string', 'regex:/^\d{1,16}(\.\d{1,4})?$/', 'gt:0'],
            'items.*.unit' => ['required', 'string', 'max:40'],
        ];
    }
}
