<?php

namespace App\Http\Requests\Settings;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class RestoreUserAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        $targetId = $this->route('user');
        $target = is_numeric($targetId) ? User::onlyTrashed()->find((int) $targetId) : null;

        return $actor instanceof User
            && $target instanceof User
            && $actor->can('restore', $target);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['current_password' => ['required', 'string', 'current_password']];
    }
}
