<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable([
    'customer_id', 'external_po_number', 'po_date', 'received_at', 'currency', 'order_amount', 'status',
    'received_by', 'customer_snapshot', 'po_snapshot',
])]
class CustomerPurchaseOrder extends Model
{
    protected function casts(): array
    {
        return [
            'po_date' => 'date',
            'received_at' => 'immutable_datetime',
            'customer_snapshot' => 'array',
            'po_snapshot' => 'array',
            'order_amount' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by')->withTrashed();
    }

    /** @return BelongsToMany<Quotation, $this, CustomerPurchaseOrderQuotation> */
    public function quotations(): BelongsToMany
    {
        return $this->belongsToMany(Quotation::class, 'customer_purchase_order_quotation')
            ->using(CustomerPurchaseOrderQuotation::class)
            ->withPivot(['quotation_snapshot', 'amount_difference'])
            ->withTimestamps();
    }

    /** @return BelongsToMany<PurchaseRequest, $this> */
    public function purchaseRequests(): BelongsToMany
    {
        return $this->belongsToMany(PurchaseRequest::class, 'customer_purchase_order_purchase_request')->withTimestamps();
    }

    /** @return BelongsToMany<VendorPurchaseOrder, $this> */
    public function vendorPurchaseOrders(): BelongsToMany
    {
        return $this->belongsToMany(VendorPurchaseOrder::class, 'customer_purchase_order_vendor_purchase_order')->withTimestamps();
    }
}
