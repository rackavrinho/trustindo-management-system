<?php

namespace App\Http\Requests\ServiceCompletions;

use App\Models\ServiceCompletionRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreServiceCompletionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', ServiceCompletionRecord::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'customer_purchase_order_id' => ['required', 'integer', Rule::exists('customer_purchase_orders', 'id')],
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')],
            'completion_date' => ['required', 'date_format:Y-m-d'],
            'service_description' => ['required', 'string', 'max:5000'],
            'work_location' => ['nullable', 'string', 'max:2000'],
            'recipient_name' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:4000'],
        ];
    }
}
