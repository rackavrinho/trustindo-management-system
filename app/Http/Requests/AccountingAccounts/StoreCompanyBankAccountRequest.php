<?php

namespace App\Http\Requests\AccountingAccounts;

use App\Models\CompanyBankAccount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCompanyBankAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', CompanyBankAccount::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'bank_name' => ['required', 'string', 'max:120'],
            'account_holder' => ['required', 'string', 'max:160'],
            'account_number' => ['required', 'string', 'min:4', 'max:50', 'regex:/^[A-Za-z0-9][A-Za-z0-9 .-]{2,48}[A-Za-z0-9]$/'],
            'currency' => ['required', 'string', 'regex:/^[A-Z]{3}$/'],
            'status' => ['sometimes', 'string', Rule::in(['active', 'inactive'])],
        ];
    }
}
