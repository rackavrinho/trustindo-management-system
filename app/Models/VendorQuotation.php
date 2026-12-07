<?php

namespace App\Models;

use App\Concerns\UsesSoftDeletesWhenColumnExists;
use App\Contracts\BusinessSoftDeletable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'quotation_uuid', 'supplier_id', 'supplier_name_snapshot', 'vendor_reference_number', 'quotation_date',
    'currency', 'amount', 'notes', 'created_by', 'department_id', 'creator_name_snapshot',
    'department_name_snapshot', 'department_code_snapshot', 'status',
])]
#[Hidden(['creator_name_snapshot', 'department_name_snapshot', 'department_code_snapshot'])]
class VendorQuotation extends Model implements BusinessSoftDeletable
{
    use UsesSoftDeletesWhenColumnExists;

    protected function casts(): array
    {
        return ['quotation_date' => 'date', 'amount' => 'decimal:2'];
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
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

    /** @return HasMany<VendorPurchaseOrder, $this> */
    public function vendorPurchaseOrders(): HasMany
    {
        return $this->hasMany(VendorPurchaseOrder::class);
    }
}
