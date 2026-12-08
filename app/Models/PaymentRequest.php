<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable([
    'request_uuid', 'requester_id', 'department_id', 'requester_name_snapshot',
    'department_name_snapshot', 'department_code_snapshot', 'payment_purpose',
    'recipient', 'amount', 'currency', 'requested_at', 'notes', 'status',
])]
class PaymentRequest extends Model
{
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'requested_at' => 'date',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id')->withTrashed();
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** @return BelongsToMany<VendorInvoice, $this> */
    public function vendorInvoices(): BelongsToMany
    {
        return $this->belongsToMany(VendorInvoice::class, 'payment_request_vendor_invoice')->withTimestamps();
    }

    /** @return BelongsToMany<PurchaseRequest, $this> */
    public function purchaseRequests(): BelongsToMany
    {
        return $this->belongsToMany(PurchaseRequest::class, 'payment_request_purchase_request')->withTimestamps();
    }
}
