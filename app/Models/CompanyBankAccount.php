<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'account_uuid', 'bank_name', 'account_holder', 'account_number_encrypted',
    'account_number_fingerprint', 'account_number_last4', 'currency', 'status',
    'created_by', 'created_department_id', 'created_department_name_snapshot',
    'created_department_code_snapshot',
])]
#[Hidden(['account_number_encrypted', 'account_number_fingerprint', 'account_number_last4'])]
class CompanyBankAccount extends Model
{
    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** @return BelongsTo<Department, $this> */
    public function createdDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'created_department_id');
    }

    public function maskedAccountNumber(): string
    {
        return '•••• '.$this->account_number_last4;
    }
}
