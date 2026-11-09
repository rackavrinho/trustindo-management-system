<?php

namespace App\Http\Requests\BankMovementReferences;

use App\Models\BankMovementReference;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreBankMovementReferenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', BankMovementReference::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'company_bank_account_id' => ['required', 'integer', 'min:1'],
            'transaction_date' => ['required', 'date_format:Y-m-d'],
            'direction' => ['required', 'string', 'in:inflow,outflow'],
            'amount' => ['required', 'string', 'regex:/^(?:0|[1-9]\d{0,17})(?:\.\d{1,2})?$/'],
            'transaction_reference' => ['nullable', 'string', 'max:150'],
            'source_description' => ['required', 'string', 'max:4000'],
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
