<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureSessionVersion
{
    /**
     * Validate the current user's authenticated session.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        $currentUser = User::query()
            ->select(['id', 'is_active', 'session_version'])
            ->whereKey($user->getAuthIdentifier())
            ->first();

        $sessionVersion = $request->session()->get('auth.session_version');

        $isValid = $currentUser !== null
            && $currentUser->is_active
            && is_int($sessionVersion)
            && $sessionVersion === $currentUser->session_version;

        if (! $isValid) {
            Auth::guard('web')->logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Sesi sudah tidak berlaku. Silakan login kembali.',
                ], 401);
            }

            return redirect()
                ->route('login')
                ->with('status', 'Sesi sudah tidak berlaku. Silakan login kembali.');
        }

        return $next($request);
    }
}
