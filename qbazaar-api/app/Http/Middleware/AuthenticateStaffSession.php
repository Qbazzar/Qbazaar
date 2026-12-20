<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;

/**
 * Ends an admin session whose password hash no longer matches the account's,
 * so changing or resetting the password signs out every other browser, and
 * sends it to the panel's own sign-in page.
 */
class AuthenticateStaffSession extends AuthenticateSession
{
    protected function redirectTo(Request $request): string
    {
        return route('admin.login');
    }
}
