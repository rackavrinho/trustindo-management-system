<?php

namespace App\Models;

use App\Concerns\UsesSoftDeletesWhenColumnExists;
use App\Contracts\BusinessSoftDeletable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'quotation_uuid', 'customer_id', 'trucking_calculation_id', 'trading_calculation_id', 'created_by', 'status',
    'currency', 'title', 'customer_purchase_order_id', 'customer_snapshot', 'source_snapshot', 'price_snapshot', 'total_amount',
])]
class Quotation extends Model implements BusinessSoftDeletable
{
    use UsesSoftDeletesWhenColumnExists;

    protected function casts(): array
    {
        return [
            'customer_snapshot' => 'array',
            'source_snapshot' => 'array',
            'price_snapshot' => 'array',
            'total_amount' => 'decimal:2',
            'released_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<TruckingCalculation, $this> */
    public function truckingCalculation(): BelongsTo
    {
        return $this->belongsTo(TruckingCalculation::class);
    }

    /** @return BelongsTo<TradingCalculation, $this> */
    public function tradingCalculation(): BelongsTo
    {
        return $this->belongsTo(TradingCalculation::class);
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

    /** @return BelongsToMany<CustomerPurchaseOrder, $this, CustomerPurchaseOrderQuotation> */
    public function customerPurchaseOrders(): BelongsToMany
    {
        return $this->belongsToMany(CustomerPurchaseOrder::class, 'customer_purchase_order_quotation')
            ->using(CustomerPurchaseOrderQuotation::class)
            ->withPivot(['quotation_snapshot', 'amount_difference'])
            ->withTimestamps();
    }

    /** @return HasMany<OperationalSchedule, $this> */
    public function operationalSchedules(): HasMany
    {
        return $this->hasMany(OperationalSchedule::class);
    }
}
