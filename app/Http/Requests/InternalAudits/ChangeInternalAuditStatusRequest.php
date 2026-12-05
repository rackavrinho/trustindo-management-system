<?php

namespace App\Http\Requests\InternalAudits;

use App\Models\InternalAudit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangeInternalAuditStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $audit = $this->route('internalAudit');

        return $audit instanceof InternalAudit && ($this->user()?->can('changeStatus', $audit) ?? false);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['status' => ['required', 'string', Rule::in(['scheduled', 'in_progress', 'completed'])]];
    }
}
