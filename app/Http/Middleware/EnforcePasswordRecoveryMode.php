<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforcePasswordRecoveryMode
{
    public function handle(Request $request, Closure $next): Response
    {
        // Keep the information page reachable while preventing email and
        // token-based reset endpoints from becoming an alternate recovery path.
        if ($request->routeIs('password.request')) {
            return $next($request);
        }

        if ($request->routeIs('password.email', 'password.reset', 'password.update')) {
            abort(404);
        }

        return $next($request);
    }
}
