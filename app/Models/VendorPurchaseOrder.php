<?php

namespace App\Models;

use App\Concerns\UsesSoftDeletesWhenColumnExists;
use App\Contracts\BusinessSoftDeletable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'purchase_order_uuid', 'supplier_id', 'supplier_name_snapshot', 'vendor_quotation_id',
    'vendor_quotation_reference_snapshot', 'draft_date', 'currency', 'notes', 'total_amount',
    'created_by', 'department_id', 'creator_name_snapshot', 'department_name_snapshot', 'released_at', 'released_by',
    'department_code_snapshot', 'status',
])]
#[Hidden(['creator_name_snapshot', 'department_name_snapshot', 'department_code_snapshot'])]
class VendorPurchaseOrder extends Model implements BusinessSoftDeletable
{
    use UsesSoftDeletesWhenColumnExists;

    protected function casts(): array
    {
        return ['draft_date' => 'date', 'total_amount' => 'decimal:2', 'released_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<VendorQuotation, $this> */
    public function vendorQuotation(): BelongsTo
    {
        return $this->belongsTo(VendorQuotation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function releaser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by')->withTrashed();
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** @return HasMany<VendorPurchaseOrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(VendorPurchaseOrderItem::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @return HasMany<VendorGoodsReceipt, $this> */
    public function goodsReceipts(): HasMany
    {
        return $this->hasMany(VendorGoodsReceipt::class);
    }

    /** @return BelongsToMany<CustomerPurchaseOrder, $this> */
    public function customerPurchaseOrders(): BelongsToMany
    {
        return $this->belongsToMany(CustomerPurchaseOrder::class, 'customer_purchase_order_vendor_purchase_order')->withTimestamps();
    }
}
