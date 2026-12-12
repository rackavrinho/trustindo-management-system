<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    use PasswordValidationRules;

    /**
     * Validate and reset the user's forgotten password.
     *
     * @param  array<string, mixed>  $input
     */
    public function reset(User $user, array $input): void
    {
        $validated = Validator::make($input, [
            'password' => $this->passwordRules(),
            'password_confirmation' => ['required', 'string'],
        ])->validate();

        DB::transaction(function () use ($user, $validated): void {
            $currentUser = User::query()
                ->lockForUpdate()
                ->findOrFail($user->id);

            if (! $currentUser->is_active) {
                throw ValidationException::withMessages([
                    'email' => 'Akun sedang dinonaktifkan. Hubungi administrator.',
                ]);
            }

            $currentUser->forceFill([
                'password' => Hash::make($validated['password']),
                'session_version' => (int) $currentUser->session_version + 1,
            ])->save();
        });

        $user->refresh();
    }
}
