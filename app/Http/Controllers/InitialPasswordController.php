<?php

namespace App\Http\Controllers;

use App\Http\Requests\ChangeInitialPasswordRequest;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\AuthorizedLandingPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class InitialPasswordController extends Controller
{
    public function edit(Request $request): Response|RedirectResponse
    {
        if ($request->user()?->must_change_password_at === null) {
            return to_route('home');
        }

        return Inertia::render('auth/initial-password');
    }

    public function update(ChangeInitialPasswordRequest $request, AuthorizedLandingPage $landingPage, AuditLogService $audit): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $version = DB::transaction(function () use ($request, $user, $audit): ?int {
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($locked->must_change_password_at === null) {
                return null;
            }
            $locked->forceFill([
                'password' => $request->validated('password'),
                'must_change_password_at' => null,
                'session_version' => $locked->session_version + 1,
                'remember_token' => Str::random(60),
            ])->save();
            $audit->recordAuthenticationEvent('authentication.password_changed', $locked, $request);

            return $locked->session_version;
        });

        if ($version === null) {
            return to_route($landingPage->routeName($user))->with('status', 'Password akun ini sudah diperbarui.');
        }

        $request->session()->put('auth.session_version', $version);
        $user->refresh();

        return to_route($landingPage->routeName($user))->with('status', 'Password awal berhasil diganti.');
    }
}
