<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PasswordUpdateRequest;
use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class SecurityController extends Controller
{
    /**
     * Update the user's password.
     */
    public function update(PasswordUpdateRequest $request, AuditLogService $audit): RedirectResponse
    {
        DB::transaction(function () use ($request, $audit): void {
            $user = $request->user();
            $user->update(['password' => $request->password]);
            $audit->recordAuthenticationEvent('authentication.password_changed', $user, $request);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Password updated.')]);

        return to_route('profile.edit');
    }
}
