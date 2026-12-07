<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\AuthorizedLandingPage;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedirectDisabledEmailVerification
{
    public function __construct(private readonly AuthorizedLandingPage $landingPage) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (config('fortify.email_verification_enabled', true)
            || ! $request->routeIs('verification.notice', 'verification.send')) {
            return $next($request);
        }

        $user = $request->user();
        if (! $user instanceof User) {
            return $next($request);
        }

        if ($request->routeIs('verification.send') && ($request->expectsJson() || $request->wantsJson())) {
            return response()->noContent();
        }

        return to_route($this->landingPage->routeName($user));
    }
}
