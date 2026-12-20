<?php

declare(strict_types=1);

namespace App\Services\Auth;

/**
 * Failed password sign-ins on the public API (email or phone).
 */
class MemberSignInThrottle extends SignInThrottle
{
    public function __construct()
    {
        parent::__construct(
            'member-signin',
            (int) config('qbazaar.auth.max_login_attempts'),
            (int) config('qbazaar.auth.max_login_attempts_per_account'),
            (int) config('qbazaar.auth.max_login_attempts_per_ip'),
            (int) config('qbazaar.auth.login_lockout_minutes') * 60,
        );
    }
}
