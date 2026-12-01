<?php

namespace App\Http\Requests\DeliveryNotes;

use App\Models\DeliveryNote;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOperationalDeliveryNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('createOperational', DeliveryNote::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'operational_schedule_id' => ['required', 'integer', 'min:1'],
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')],
            'delivery_date' => ['required', 'date_format:Y-m-d'],
            'origin_address' => ['required', 'string', 'max:2000'],
            'destination_address' => ['required', 'string', 'max:2000'],
            'vehicle_details' => ['nullable', 'string', 'max:160'],
            'driver_name' => ['nullable', 'string', 'max:160'],
            'recipient_name' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:4000'],
        ];
    }
}
