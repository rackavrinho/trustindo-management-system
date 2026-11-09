<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'delivery_uuid', 'customer_purchase_order_id', 'customer_id', 'delivery_date', 'origin_address', 'destination_address',
    'vehicle_details', 'driver_name', 'recipient_name', 'notes', 'status', 'created_by', 'customer_snapshot',
    'po_snapshot', 'delivery_snapshot',
])]
class DeliveryNote extends Model
{
    protected function casts(): array
    {
        return [
            'delivery_date' => 'date',
            'customer_snapshot' => 'array',
            'po_snapshot' => 'array',
            'delivery_snapshot' => 'array',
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
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<DeliveryNoteItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(DeliveryNoteItem::class);
    }
}
