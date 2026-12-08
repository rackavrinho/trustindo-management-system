<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'completion_uuid', 'customer_purchase_order_id', 'customer_id', 'completion_date', 'service_description', 'work_location',
    'recipient_name', 'notes', 'status', 'created_by', 'customer_snapshot', 'po_snapshot', 'service_snapshot',
])]
class ServiceCompletionRecord extends Model
{
    protected function casts(): array
    {
        return [
            'completion_date' => 'date',
            'customer_snapshot' => 'array',
            'po_snapshot' => 'array',
            'service_snapshot' => 'array',
        ];
    }

    /** @return BelongsTo<CustomerPurchaseOrder, $this> */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(CustomerPurchaseOrder::class, 'customer_purchase_order_id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
