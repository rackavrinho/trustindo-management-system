<?php

namespace App\Models;

use App\Concerns\UsesSoftDeletesWhenColumnExists;
use App\Contracts\BusinessSoftDeletable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'calculation_uuid', 'customer_id', 'created_by', 'department_id', 'recalculated_from_id', 'status', 'currency',
    'vehicle_unit', 'input_snapshot', 'cost_breakdown_snapshot', 'result_snapshot', 'total_capital',
    'markup_percent', 'markup_amount', 'selling_price',
])]
class TruckingCalculation extends Model implements BusinessSoftDeletable
{
    use UsesSoftDeletesWhenColumnExists;

    protected function casts(): array
    {
        return [
            'input_snapshot' => 'array',
            'cost_breakdown_snapshot' => 'array',
            'result_snapshot' => 'array',
            'total_capital' => 'decimal:2',
            'markup_percent' => 'decimal:4',
            'markup_amount' => 'decimal:2',
            'selling_price' => 'decimal:2',
        ];
    }

    public function hasPositiveCalculatedValues(): bool
    {
        $snapshotSellingPrice = data_get($this->result_snapshot, 'selling_price');

        return $this->total_capital > 0
            && $this->selling_price > 0
            && is_numeric($snapshotSellingPrice) && (float) $snapshotSellingPrice > 0;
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

    /** @return BelongsTo<TruckingCalculation, $this> */
    public function recalculatedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'recalculated_from_id');
    }

    /** @return BelongsTo<TruckingCalculation, $this> */
    public function recalculation(): BelongsTo
    {
        return $this->belongsTo(self::class, 'recalculated_from_id');
    }
}
