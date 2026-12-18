<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Models\User;
use App\Services\Auth\AccountFinder;
use App\Services\Auth\DeviceContext;
use App\Services\Auth\LoginAttemptLimiter;
use App\Services\Auth\SignInResult;

/**
 * Password sign-in by email OR Qatari phone, kept for existing clients while
 * they move to email codes (the route is switched off by
 * AUTH_PASSWORD_LOGIN_ENABLED=false).
 */
class LoginUserAction
{
    public function __construct(
        private readonly LoginAttemptLimiter $loginAttempts,
        private readonly AccountFinder $accounts,
        private readonly CompleteSignInAction $completeSignIn,
    ) {}

    /**
     * @throws DomainException
     */
    public function execute(string $identifier, string $password, DeviceContext $device): SignInResult
    {
        $user = $this->accounts->byIdentifier($identifier);
        $lockKey = $this->lockKey($user, $identifier, $device);

        $this->loginAttempts->ensureNotLockedOut($lockKey);

        if ($user === null || ! $user->passwordMatches($password)) {
            $this->loginAttempts->recordFailure($lockKey);

            throw new DomainException(ErrorCode::AUTH_INVALID_CREDENTIALS);
        }

        $this->loginAttempts->clear($lockKey);

        return $this->completeSignIn->execute($user, $device);
    }

    /**
     * A shared demo account has a public password, so a stranger's wrong
     * guesses must not lock it for everyone: its count is kept per address.
     */
    private function lockKey(?User $user, string $identifier, DeviceContext $device): string
    {
        return $user?->is_demo ? $identifier . '|' . $device->ip : $identifier;
    }
}
