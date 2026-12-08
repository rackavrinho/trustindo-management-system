<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password as PasswordFacade;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AdministrativePasswordResetService
{
    /**
     * Reset a business user's password without returning or persisting the secret.
     */
    public function reset(User $actor, User $target, string $temporaryPassword, string $actorPassword, Request $request): void
    {
        DB::transaction(function () use ($actor, $target, $temporaryPassword, $actorPassword, $request): void {
            $lockedActor = User::query()->lockForUpdate()->findOrFail($actor->id);
            $lockedTarget = User::query()->lockForUpdate()->findOrFail($target->id);

            if (! $lockedActor->can('resetPassword', $lockedTarget)) {
                abort(403);
            }

            if (! Hash::check($actorPassword, $lockedActor->password)) {
                throw ValidationException::withMessages([
                    'current_password' => 'Password Super Admin saat ini tidak sesuai.',
                ]);
            }

            $broker = PasswordFacade::broker(config('fortify.passwords'));
            if (! $broker instanceof PasswordBroker) {
                throw new \LogicException('Password broker does not support token revocation.');
            }

            $lockedTarget->forceFill([
                'password' => Hash::make($temporaryPassword),
                'must_change_password_at' => now(),
                'session_version' => (int) $lockedTarget->session_version + 1,
                'remember_token' => Str::random(60),
            ])->save();

            $broker->deleteToken($lockedTarget);

            app(AuditLogService::class)->recordAdministrativePasswordReset(
                subject: $lockedTarget,
                actor: $lockedActor,
                request: $request,
            );
        });
    }
}
