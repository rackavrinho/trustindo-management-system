<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforcePasswordRecoveryMode
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('password_recovery.mode') === 'email') {
            return $next($request);
        }

        // Keep the information page reachable while preventing all token-based
        // reset endpoints from becoming a bypass in assisted mode.
        if ($request->routeIs('password.request')) {
            return $next($request);
        }

        if ($request->routeIs('password.email', 'password.reset', 'password.update')) {
            abort(404);
        }

        return $next($request);
    }
}
