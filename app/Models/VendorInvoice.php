<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable([
    'invoice_uuid', 'vendor_name', 'vendor_name_normalized', 'vendor_invoice_number',
    'vendor_invoice_number_normalized', 'duplicate_fingerprint', 'invoice_date', 'amount',
    'supplier_id',
    'currency', 'description', 'requester_id', 'department_id', 'requester_name_snapshot',
    'department_name_snapshot', 'department_code_snapshot', 'status',
])]
#[Hidden(['vendor_name_normalized', 'vendor_invoice_number_normalized', 'duplicate_fingerprint'])]
class VendorInvoice extends Model
{
    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'invoice_date' => 'date'];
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

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsToMany<VendorPurchaseOrder, $this> */
    public function vendorPurchaseOrders(): BelongsToMany
    {
        return $this->belongsToMany(VendorPurchaseOrder::class, 'vendor_invoice_vendor_purchase_order')->withTimestamps();
    }

    /** @return BelongsToMany<VendorGoodsReceipt, $this> */
    public function goodsReceipts(): BelongsToMany
    {
        return $this->belongsToMany(VendorGoodsReceipt::class, 'vendor_invoice_vendor_goods_receipt')->withTimestamps();
    }

    /** @return BelongsToMany<PaymentRequest, $this> */
    public function paymentRequests(): BelongsToMany
    {
        return $this->belongsToMany(PaymentRequest::class, 'payment_request_vendor_invoice')->withTimestamps();
    }
}
