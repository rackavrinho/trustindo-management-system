<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $employee_id
 * @property Carbon $attendance_date
 * @property Carbon|null $check_in_at
 * @property Carbon|null $check_out_at
 * @property string|null $notes
 * @property int $created_by
 */
#[Fillable(['submission_token', 'employee_id', 'attendance_date', 'check_in_at', 'check_out_at', 'notes', 'created_by'])]
class EmployeeAttendanceRecord extends Model
{
    protected function casts(): array
    {
        return ['attendance_date' => 'date', 'check_in_at' => 'immutable_datetime', 'check_out_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
