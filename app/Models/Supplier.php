<?php

namespace App\Models;

use App\Concerns\UsesSoftDeletesWhenColumnExists;
use App\Contracts\BusinessSoftDeletable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'contact_person', 'email', 'phone', 'address', 'created_by'])]
class Supplier extends Model implements BusinessSoftDeletable
{
    use UsesSoftDeletesWhenColumnExists;

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** @return HasMany<VendorPurchaseOrder, $this> */
    public function vendorPurchaseOrders(): HasMany
    {
        return $this->hasMany(VendorPurchaseOrder::class);
    }

    /** @return HasMany<VendorQuotation, $this> */
    public function vendorQuotations(): HasMany
    {
        return $this->hasMany(VendorQuotation::class);
    }
}
