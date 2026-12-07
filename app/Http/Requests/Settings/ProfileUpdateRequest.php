<?php

namespace App\Http\Requests\Settings;

use App\Concerns\ProfileValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ProfileUpdateRequest extends FormRequest
{
    use ProfileValidationRules;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $emailChanged = mb_strtolower(trim((string) $this->input('email'))) !== mb_strtolower($this->user()->email);

        return [
            ...$this->profileRules($this->user()->id),
            'current_password' => $emailChanged
                ? ['required', 'string', 'current_password']
                : ['prohibited'],
        ];
    }
}
