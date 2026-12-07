<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** @property Carbon|null $join_date */
#[Fillable(['employee_number', 'name', 'department_id', 'position_id', 'employment_status', 'join_date', 'created_by'])]
class Employee extends Model
{
    /** @return HasMany<EmployeeAttendanceRecord, $this> */
    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(EmployeeAttendanceRecord::class);
    }

    /** @return HasMany<EmployeeLeaveRecord, $this> */
    public function leaveRecords(): HasMany
    {
        return $this->hasMany(EmployeeLeaveRecord::class);
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** @return BelongsTo<Position, $this> */
    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    protected function casts(): array
    {
        return ['join_date' => 'date', 'created_at' => 'datetime', 'updated_at' => 'datetime'];
    }
}
