<?php

use App\Http\Middleware\ApplySecurityHeaders;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;

it('adds browser security headers and keeps CSP in report-only mode', function () {
    $this->get('/login')
        ->assertOk()
        ->assertHeader('Content-Security-Policy-Report-Only')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Permissions-Policy', 'camera=(), geolocation=(), microphone=()')
        ->assertHeaderMissing('Content-Security-Policy');
});

it('only emits HSTS on HTTPS requests', function () {
    $this->get('/login')
        ->assertOk()
        ->assertHeaderMissing('Strict-Transport-Security');

    $request = Request::create('https://trustindo.test/login');
    $response = app(ApplySecurityHeaders::class)->handle($request, fn () => response('ok'));

    expect($response->headers->get('Strict-Transport-Security'))->toBe('max-age=31536000');
});

it('supports secure session cookies and keeps browser protections enabled', function () {
    Config::set('session.secure', true);

    $response = $this->get('/login')->assertOk();
    $sessionCookie = collect($response->baseResponse->headers->getCookies())
        ->first(fn ($cookie) => $cookie->getName() === config('session.cookie'));

    expect($sessionCookie)->not->toBeNull()
        ->and($sessionCookie->isSecure())->toBeTrue()
        ->and($sessionCookie->isHttpOnly())->toBeTrue()
        ->and($sessionCookie->getSameSite())->toBe('lax');
});
