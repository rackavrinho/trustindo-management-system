<?php

namespace App\Http\Requests\PurchaseRequests;

use App\Models\PurchaseRequest;
use App\Models\User;
use App\Services\CustomerPurchaseOrderReferenceAuthorization;
use App\Services\PurchaseRequestAuthorization;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePurchaseRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', PurchaseRequest::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $actor = $this->user();
        $departmentAssignmentRequired = $actor instanceof User
            && app(PurchaseRequestAuthorization::class)->requiresExplicitDepartment($actor);

        return [
            'department_id' => $departmentAssignmentRequired
                ? ['required', 'integer', Rule::exists('departments', 'id')->where(fn ($query) => $query->where('code', 'ACC')->where('is_active', true))]
                : ['prohibited'],
            'description' => ['required', 'string', 'max:5000'],
            'customer_purchase_order_ids' => ['sometimes', 'array', 'max:50'],
            'customer_purchase_order_ids.*' => ['required', 'integer', 'distinct', 'exists:customer_purchase_orders,id'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'string', 'regex:/^(?:0|[1-9]\d{0,8})(?:\.\d{1,3})?$/', 'gt:0'],
            'items.*.unit' => ['required', 'string', 'max:30'],
            'items.*.estimated_unit_price' => ['required', 'string', 'regex:/^(?:0|[1-9]\d{0,11})(?:\.\d{1,2})?$/'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $ids = array_values(array_map('intval', $this->input('customer_purchase_order_ids', [])));
            $actor = $this->user();
            if (! $actor instanceof User || count(app(CustomerPurchaseOrderReferenceAuthorization::class)->eligibleIds($actor, 'purchase_request', $ids)) !== count($ids)) {
                $validator->errors()->add('customer_purchase_order_ids', 'Satu atau lebih Customer PO tidak tersedia untuk direferensikan.');
            }
        });
    }
}
