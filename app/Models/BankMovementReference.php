<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'movement_uuid', 'company_bank_account_id', 'bank_name_snapshot', 'account_number_last4_snapshot',
    'currency_snapshot', 'transaction_date', 'direction', 'amount', 'transaction_reference',
    'source_description', 'created_by', 'created_department_id', 'created_by_name_snapshot',
    'created_department_name_snapshot', 'created_department_code_snapshot', 'verification_status',
    'matching_status',
])]
#[Hidden(['account_number_last4_snapshot'])]
class BankMovementReference extends Model
{
    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'transaction_date' => 'date'];
    }

    /** @return BelongsTo<CompanyBankAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(CompanyBankAccount::class, 'company_bank_account_id');
    }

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
        return '•••• '.$this->account_number_last4_snapshot;
    }
}
