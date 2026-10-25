<?php

namespace App\Listeners;

use App\Models\User;
use Illuminate\Auth\Events\Login;

class BindSessionVersionOnLogin
{
    /**
     * Create the event listener.
     */
    public function __construct()
    {
        //
    }

    /**
     * Bind the authenticated user's session version.
     */
    public function handle(Login $event): void
    {
        if ($event->guard !== 'web' || ! $event->user instanceof User) {
            return;
        }

        session()->put(
            'auth.session_version',
            (int) $event->user->session_version
        );
    }
}
