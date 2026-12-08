<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireInitialPasswordChange
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User && $user->must_change_password_at !== null
            && ! $request->routeIs('account.initial-password.edit', 'account.initial-password.update')) {
            return redirect()->route('account.initial-password.edit');
        }

        return $next($request);
    }
}
