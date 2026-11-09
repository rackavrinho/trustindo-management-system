<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

class CustomerPurchaseOrderQuotation extends Pivot
{
    protected $table = 'customer_purchase_order_quotation';

    public $incrementing = true;

    protected function casts(): array
    {
        return [
            'quotation_snapshot' => 'array',
            'amount_difference' => 'decimal:2',
        ];
    }
}
