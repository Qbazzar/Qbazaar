<?php

declare(strict_types=1);

namespace App\Services\Demo;

use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Models\User;

/**
 * The shared test accounts publish their password on the sign-in page, so
 * whatever would lock another visitor out or hand the account to someone
 * (password, email, phone, sessions, deletion, two-factor) is refused here.
 */
class DemoAccountGuard
{
    public function isDemo(?User $user): bool
    {
        return $user !== null && $user->is_demo;
    }

    /**
     * @throws DomainException ACCOUNT_007 for a demo account
     */
    public function ensureNotDemo(User $user): void
    {
        if ($this->isDemo($user)) {
            throw new DomainException(ErrorCode::ACCOUNT_DEMO_PROTECTED);
        }
    }
}
