<?php

namespace App\Http\Requests\PaymentRequests;

use App\Models\PaymentRequest;
use App\Models\User;
use App\Services\PaymentRequestAuthorization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StorePaymentRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', PaymentRequest::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $actor = $this->user();
        $departmentAssignmentRequired = $actor instanceof User
            && app(PaymentRequestAuthorization::class)->requiresExplicitDepartment($actor);

        return [
            'department_id' => $departmentAssignmentRequired
                ? ['required', 'integer', Rule::exists('departments', 'id')->where(fn ($query) => $query->where('code', 'ACC')->where('is_active', true))]
                : ['prohibited'],
            'payment_purpose' => ['required', 'string', 'max:500'],
            'recipient' => ['required', 'string', 'max:200'],
            'amount' => ['required', 'string', 'regex:/^(?:0|[1-9]\d{0,17})(?:\.\d{1,2})?$/'],
            'currency' => ['required', 'string', 'regex:/^[A-Z]{3}$/'],
            'requested_at' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'vendor_invoice_ids' => ['sometimes', 'array', 'max:20'],
            'vendor_invoice_ids.*' => ['required', 'integer', 'distinct'],
            'purchase_request_ids' => ['sometimes', 'array', 'max:20'],
            'purchase_request_ids.*' => ['required', 'integer', 'distinct'],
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
