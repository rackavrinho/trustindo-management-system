<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

class CustomerInvoicePurchaseOrder extends Pivot
{
    protected $table = 'customer_invoice_purchase_order';

    public $incrementing = true;

    protected function casts(): array
    {
        return ['purchase_order_snapshot' => 'array'];
    }
}
