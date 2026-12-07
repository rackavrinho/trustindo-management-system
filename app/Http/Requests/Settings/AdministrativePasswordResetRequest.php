<?php

namespace App\Http\Requests\Settings;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class AdministrativePasswordResetRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        $target = $this->route('user');

        return $actor instanceof User
            && $target instanceof User
            && $actor->can('resetPassword', $target);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'password' => ['required', 'string', Password::default(), 'confirmed', 'different:current_password'],
            'password_confirmation' => ['required', 'string'],
            'current_password' => ['required', 'string', 'current_password'],
        ];
    }
}
