<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Models\User;
use App\Services\Auth\AccountFinder;
use App\Services\Auth\DeviceContext;
use App\Services\Auth\MemberSignInThrottle;
use App\Services\Auth\SignInResult;
use App\Support\DummyPasswordCheck;

/**
 * Password sign-in by email OR Qatari phone, kept for existing clients while
 * they move to email codes (the route is switched off by
 * AUTH_PASSWORD_LOGIN_ENABLED=false).
 */
class LoginUserAction
{
    public function __construct(
        private readonly MemberSignInThrottle $throttle,
        private readonly AccountFinder $accounts,
        private readonly CompleteSignInAction $completeSignIn,
        private readonly DummyPasswordCheck $dummyCheck,
    ) {}

    /**
     * @throws DomainException
     */
    public function execute(string $identifier, string $password, DeviceContext $device): SignInResult
    {
        $user = $this->accounts->byIdentifier($identifier);

        // A shared demo account has a public password, so strangers' wrong
        // guesses must not lock it for everyone: it is counted per address only.
        $perAccount = ! $user?->is_demo;

        $this->ensureNotLockedOut($identifier, $device->ip, $perAccount);

        $user = $this->verified($user, $password);

        if ($user === null) {
            $this->throttle->recordFailure($identifier, $device->ip, $perAccount);

            throw new DomainException(ErrorCode::AUTH_INVALID_CREDENTIALS);
        }

        $this->throttle->clear($identifier, $device->ip);

        return $this->completeSignIn->execute($user, $device);
    }

    /**
     * @throws DomainException
     */
    private function ensureNotLockedOut(string $identifier, string $ip, bool $perAccount): void
    {
        $seconds = $this->throttle->lockedForSeconds($identifier, $ip, $perAccount);

        if ($seconds !== null) {
            throw new DomainException(ErrorCode::AUTH_RATE_LIMITED, details: ['retry_after' => $seconds]);
        }
    }

    private function verified(?User $user, string $password): ?User
    {
        if ($user === null || ! $user->hasPassword()) {
            $this->dummyCheck->run($password);

            return null;
        }

        return $user->passwordMatches($password) ? $user : null;
    }
}
