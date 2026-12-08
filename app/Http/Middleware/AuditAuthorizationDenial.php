<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\AuditLogService;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuditAuthorizationDenial
{
    public function handle(Request $request, Closure $next): Response
    {
        try {
            $response = $next($request);

            if ($response->getStatusCode() === 403) {
                $this->record($request);
            }

            return $response;
        } catch (AuthorizationException $exception) {
            $this->record($request);
            throw $exception;
        }
    }

    private function record(Request $request): void
    {
        $actor = $request->user();

        if (! $actor instanceof User || $request->route() === null) {
            return;
        }

        try {
            app(AuditLogService::class)->recordAuthorizationDenied(
                $actor,
                (string) ($request->route()->getName() ?? 'unnamed'),
                $request->method(),
                $request,
            );
        } catch (\Throwable) {
            // Keep the authorization response unchanged if audit storage is unavailable.
        }
    }
}
