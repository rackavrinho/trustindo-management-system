<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['vendor_purchase_order_id', 'description', 'quantity', 'unit', 'unit_price', 'line_total', 'sort_order'])]
class VendorPurchaseOrderItem extends Model
{
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'unit_price' => 'decimal:2',
            'line_total' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<VendorPurchaseOrder, $this> */
    public function vendorPurchaseOrder(): BelongsTo
    {
        return $this->belongsTo(VendorPurchaseOrder::class);
    }

    /** @return HasMany<VendorGoodsReceiptItem, $this> */
    public function goodsReceiptItems(): HasMany
    {
        return $this->hasMany(VendorGoodsReceiptItem::class, 'vendor_purchase_order_item_id');
    }
}
