<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'vendor_goods_receipt_id', 'vendor_purchase_order_id', 'vendor_purchase_order_item_id',
    'description_snapshot', 'unit_snapshot', 'quantity',
])]
class VendorGoodsReceiptItem extends Model
{
    protected function casts(): array
    {
        return ['quantity' => 'decimal:3'];
    }

    /** @return BelongsTo<VendorGoodsReceipt, $this> */
    public function goodsReceipt(): BelongsTo
    {
        return $this->belongsTo(VendorGoodsReceipt::class, 'vendor_goods_receipt_id');
    }

    /** @return BelongsTo<VendorPurchaseOrderItem, $this> */
    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(VendorPurchaseOrderItem::class, 'vendor_purchase_order_item_id');
    }
}
