<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;

/**
 * Ends an admin session whose password hash no longer matches the account's,
 * so changing or resetting the password signs out every other browser, and
 * sends it to the panel's own sign-in page.
 */
class AuthenticateStaffSession extends AuthenticateSession
{
    // The panel always signs in through the session guard, whatever the default is.
    protected function guard(): Guard|StatefulGuard
    {
        return $this->auth->guard('web');
    }

    protected function redirectTo(Request $request): string
    {
        return route('admin.login');
    }
}
