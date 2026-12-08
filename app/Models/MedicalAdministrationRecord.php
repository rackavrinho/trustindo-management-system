<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $employee_id
 * @property Carbon $scheduled_date
 * @property Carbon|null $completed_date
 * @property int $created_by
 */
#[Fillable(['submission_token', 'employee_id', 'scheduled_date', 'completed_date', 'created_by'])]
class MedicalAdministrationRecord extends Model
{
    protected function casts(): array
    {
        return ['scheduled_date' => 'date', 'completed_date' => 'date'];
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
