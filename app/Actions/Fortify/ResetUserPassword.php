<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    use PasswordValidationRules;

    /**
     * Validate and reset the user's forgotten password.
     *
     * @param  array<string, string>  $input
     */
    public function reset(User $user, array $input): void
    {
        DB::transaction(function () use ($user, $input): void {
            $currentUser = User::query()
                ->lockForUpdate()
                ->findOrFail($user->id);

            if (! $currentUser->is_active) {
                throw ValidationException::withMessages([
                    'email' => 'Akun sedang dinonaktifkan. Hubungi administrator.',
                ]);
            }

            $currentUser->forceFill([
                'password' => Hash::make($input['password']),
                'session_version' => (int) $currentUser->session_version + 1,
            ])->save();
        });

        $user->refresh();
    }
}
