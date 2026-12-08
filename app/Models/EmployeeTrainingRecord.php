<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $employee_id
 * @property string $training_name
 * @property string|null $provider
 * @property Carbon $start_date
 * @property Carbon|null $end_date
 * @property string|null $notes
 * @property int $created_by
 */
#[Fillable(['submission_token', 'employee_id', 'training_name', 'provider', 'start_date', 'end_date', 'notes', 'created_by'])]
class EmployeeTrainingRecord extends Model
{
    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date'];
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
