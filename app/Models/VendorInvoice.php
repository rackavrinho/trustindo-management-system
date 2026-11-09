<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'invoice_uuid', 'vendor_name', 'vendor_name_normalized', 'vendor_invoice_number',
    'vendor_invoice_number_normalized', 'duplicate_fingerprint', 'invoice_date', 'amount',
    'currency', 'description', 'requester_id', 'department_id', 'requester_name_snapshot',
    'department_name_snapshot', 'department_code_snapshot', 'status',
])]
#[Hidden(['vendor_name_normalized', 'vendor_invoice_number_normalized', 'duplicate_fingerprint'])]
class VendorInvoice extends Model
{
    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'invoice_date' => 'date'];
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }
}
