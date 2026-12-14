<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Models\User;
use App\Support\IdentifierNormalizer;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Locks an account identifier after repeated failed sign-ins, whatever IP
 * they come from, so credential stuffing spread across many addresses still
 * stops after a few guesses. The per-IP `auth` route limiter covers the
 * opposite case.
 *
 * forStepUp() keeps a separate count, per account, of wrong current
 * passwords typed to confirm an account change.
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

    /**
     * Lifts the lock on every name the account can be signed in by, for
     * flows that prove ownership more strongly than a password does.
     */
    public function clearForUser(User $user): void
    {
        foreach (array_filter([$user->email, $user->phone]) as $identifier) {
            $this->clear($identifier);
        }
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
