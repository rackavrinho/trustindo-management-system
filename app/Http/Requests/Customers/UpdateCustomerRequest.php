<?php

namespace App\Http\Requests\Customers;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCustomerRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $user = $this->user();
        $customer = $this->route('customer');

        if (! $user instanceof User ||
            ! $customer instanceof Customer) {
            return false;
        }

        return $user->can('update', $customer);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $customer = $this->route('customer');

        return [
            'customer_code' => [
                'sometimes',
                'nullable',
                'string',
                'max:40',
                Rule::unique('customers', 'customer_code')
                    ->ignore($customer),
            ],
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:200',
            ],
            'responsible_user_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('users', 'id')
                    ->where('is_active', true),
            ],
            'notes' => [
                'sometimes',
                'nullable',
                'string',
                'max:5000',
            ],
        ];
    }
}
