<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable([
    'invoice_uuid', 'customer_id', 'created_by', 'draft_date', 'currency', 'total_amount', 'status',
    'customer_snapshot', 'billing_snapshot', 'invoice_snapshot',
])]
class CustomerInvoice extends Model
{
    protected function casts(): array
    {
        return [
            'draft_date' => 'date',
            'total_amount' => 'decimal:2',
            'customer_snapshot' => 'array',
            'billing_snapshot' => 'array',
            'invoice_snapshot' => 'array',
        ];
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

    /** @return BelongsToMany<CustomerPurchaseOrder, $this, CustomerInvoicePurchaseOrder> */
    public function purchaseOrders(): BelongsToMany
    {
        return $this->belongsToMany(CustomerPurchaseOrder::class, 'customer_invoice_purchase_order')
            ->using(CustomerInvoicePurchaseOrder::class)
            ->withPivot('purchase_order_snapshot')
            ->withTimestamps();
    }

    /** @return BelongsToMany<OperationalReconciliation, $this> */
    public function operationalReconciliations(): BelongsToMany
    {
        return $this->belongsToMany(OperationalReconciliation::class, 'customer_invoice_operational_reconciliation')->withTimestamps();
    }
}
