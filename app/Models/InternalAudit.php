<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** @property Carbon $scheduled_date */
#[Fillable(['submission_token', 'audit_number', 'title', 'audit_type', 'department_id', 'auditor_employee_id', 'scheduled_date', 'scope', 'created_by'])]
class InternalAudit extends Model
{
    protected function casts(): array
    {
        return ['scheduled_date' => 'date'];
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** @return BelongsTo<Employee, $this> */
    public function auditor(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'auditor_employee_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
