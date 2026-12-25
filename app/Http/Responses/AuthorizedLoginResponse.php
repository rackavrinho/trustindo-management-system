<?php

namespace App\Http\Responses;

use App\Models\User;
use App\Services\AuthorizedLandingPage;
use Laravel\Fortify\Contracts\LoginResponse;
use Symfony\Component\HttpFoundation\Response;

class AuthorizedLoginResponse implements LoginResponse
{
    public function __construct(private readonly AuthorizedLandingPage $landingPage) {}

    public function toResponse($request): Response
    {
        if ($request->wantsJson()) {
            return response()->json(['two_factor' => false]);
        }

        $user = $request->user();

        return $user instanceof User
            ? redirect()->intended(route($this->landingPage->routeName($user)))
            : redirect()->route('login');
    }
}
