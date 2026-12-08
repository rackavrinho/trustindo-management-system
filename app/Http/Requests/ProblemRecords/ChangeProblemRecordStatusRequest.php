<?php

namespace App\Http\Requests\ProblemRecords;

use App\Models\ProblemRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangeProblemRecordStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $record = $this->route('problemRecord');

        return $record instanceof ProblemRecord && ($this->user()?->can('changeStatus', $record) ?? false);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['status' => ['required', 'string', Rule::in(['open', 'in_progress', 'completed'])]];
    }
}
