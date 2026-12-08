<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'receipt_uuid', 'vendor_purchase_order_id', 'purchase_order_uuid_snapshot', 'supplier_name_snapshot',
    'recorded_date', 'source_reference', 'notes', 'created_by', 'department_id',
    'creator_name_snapshot', 'department_name_snapshot', 'department_code_snapshot', 'status',
])]
#[Hidden(['creator_name_snapshot', 'department_name_snapshot', 'department_code_snapshot'])]
class VendorGoodsReceipt extends Model
{
    protected function casts(): array
    {
        return ['recorded_date' => 'date'];
    }

    /** @return BelongsTo<VendorPurchaseOrder, $this> */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(VendorPurchaseOrder::class, 'vendor_purchase_order_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** @return HasMany<VendorGoodsReceiptItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(VendorGoodsReceiptItem::class)->orderBy('id');
    }
}
