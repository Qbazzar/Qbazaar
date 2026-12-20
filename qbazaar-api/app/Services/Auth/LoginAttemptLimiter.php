<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Support\IdentifierNormalizer;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Locks a key after repeated wrong passwords typed to confirm an account
 * change. forStepUp() keeps that count per account, whatever IP it comes
 * from. Password sign-in has its own throttle (MemberSignInThrottle).
 */
class LoginAttemptLimiter
{
    public function __construct(private readonly string $scope = 'login-identifier') {}

    public static function forStepUp(): self
    {
        return new self('step-up-password');
    }

    /**
     * @throws DomainException
     */
    public function ensureNotLockedOut(string $identifier): void
    {
        if (! RateLimiter::tooManyAttempts($this->key($identifier), $this->maxAttempts())) {
            return;
        }

        throw new DomainException(
            ErrorCode::AUTH_RATE_LIMITED,
            details: ['retry_after' => $this->lockedForSeconds($identifier)],
        );
    }

    /**
     * Returns true once the failure used up the last attempt, so the
     * identifier is locked out from now on.
     */
    public function recordFailure(string $identifier): bool
    {
        $attempts = RateLimiter::hit($this->key($identifier), (int) config('qbazaar.auth.login_lockout_minutes') * 60);

        return $attempts >= $this->maxAttempts();
    }

    public function lockedForSeconds(string $identifier): int
    {
        return RateLimiter::availableIn($this->key($identifier));
    }

    public function clear(string $identifier): void
    {
        RateLimiter::clear($this->key($identifier));
    }

    private function maxAttempts(): int
    {
        return (int) config('qbazaar.auth.max_login_attempts');
    }

    private function key(string $identifier): string
    {
        return $this->scope . ':' . hash('sha256', IdentifierNormalizer::normalize($identifier));
    }
}
