<?php

declare(strict_types=1);

namespace App\Services\Auth;

/**
 * Failed password sign-ins on the admin panel.
 */
class StaffSignInThrottle extends SignInThrottle
{
    public function __construct()
    {
        parent::__construct(
            'staff-signin',
            (int) config('qbazaar.admin.login_max_attempts'),
            (int) config('qbazaar.admin.login_max_attempts_per_account'),
            (int) config('qbazaar.admin.login_max_attempts_per_ip'),
            (int) config('qbazaar.admin.login_lockout_seconds'),
        );
    }
}
