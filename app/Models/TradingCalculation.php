<?php

namespace App\Models;

use App\Concerns\UsesSoftDeletesWhenColumnExists;
use App\Contracts\BusinessSoftDeletable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'calculation_uuid', 'customer_id', 'created_by', 'department_id', 'recalculated_from_id', 'transaction_name', 'status', 'currency',
    'input_snapshot', 'items_snapshot', 'costs_snapshot', 'result_snapshot', 'total_capital', 'markup_percent',
    'markup_amount', 'selling_price',
])]
class TradingCalculation extends Model implements BusinessSoftDeletable
{
    use UsesSoftDeletesWhenColumnExists;

    protected function casts(): array
    {
        return [
            'input_snapshot' => 'array',
            'items_snapshot' => 'array',
            'costs_snapshot' => 'array',
            'result_snapshot' => 'array',
            'total_capital' => 'decimal:2',
            'markup_percent' => 'decimal:4',
            'markup_amount' => 'decimal:2',
            'selling_price' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** @return BelongsTo<TradingCalculation, $this> */
    public function recalculatedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'recalculated_from_id');
    }
}
