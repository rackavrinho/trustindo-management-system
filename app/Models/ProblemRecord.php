<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** @property Carbon $reported_date
 * @property Carbon|null $due_date
 */
#[Fillable(['submission_token', 'problem_number', 'title', 'problem_type', 'description', 'department_id', 'responsible_employee_id', 'reported_date', 'due_date', 'follow_up', 'created_by'])]
class ProblemRecord extends Model
{
    protected function casts(): array
    {
        return ['reported_date' => 'date', 'due_date' => 'date'];
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** @return BelongsTo<Employee, $this> */
    public function responsible(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'responsible_employee_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
