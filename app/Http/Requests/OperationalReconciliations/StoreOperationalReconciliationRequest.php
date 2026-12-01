<?php

namespace App\Http\Requests\OperationalReconciliations;

use App\Models\OperationalReconciliation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOperationalReconciliationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', OperationalReconciliation::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'delivery_note_ids' => ['required', 'array', 'min:1', 'max:100'],
            'delivery_note_ids.*' => ['required', 'integer', 'distinct', Rule::exists('delivery_notes', 'id')],
        ];
    }
}
