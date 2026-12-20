<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Support\IdentifierNormalizer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Counts failed password sign-ins three ways, so a stranger cannot lock an
 * account out cheaply while guessing spread over many addresses still slows:
 *
 *  - per account + IP: the tight limit, which is what locks a guesser out;
 *  - per account, any IP: a much higher ceiling for distributed guessing;
 *  - per IP, any account: a ceiling for one address trying many accounts.
 *
 * Subclasses only choose the scope and the limits.
 */
abstract class SignInThrottle
{
    public function __construct(
        private readonly string $scope,
        private readonly int $pairMax,
        private readonly int $accountMax,
        private readonly int $ipMax,
        private readonly int $lockoutSeconds,
    ) {}

    /**
     * Seconds left on whichever limit is hit, or null while sign-in is open.
     * $perAccount false skips the account-wide ceiling (shared demo accounts).
     */
    public function lockedForSeconds(string $identifier, string $ip, bool $perAccount = true): ?int
    {
        $keys = [$this->pairKey($identifier, $ip) => $this->pairMax, $this->ipKey($ip) => $this->ipMax];

        if ($perAccount) {
            $keys[$this->accountKey($identifier)] = $this->accountMax;
        }

        $seconds = 0;
        foreach ($keys as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $seconds = max($seconds, RateLimiter::availableIn($key));
            }
        }

        return $seconds > 0 ? $seconds : null;
    }

    /**
     * Returns true once this failure used up the account + IP allowance.
     */
    public function recordFailure(string $identifier, string $ip, bool $perAccount = true): bool
    {
        $pairHits = RateLimiter::hit($this->pairKey($identifier, $ip), $this->lockoutSeconds);
        RateLimiter::hit($this->ipKey($ip), $this->lockoutSeconds);

        if ($perAccount) {
            RateLimiter::hit($this->accountKey($identifier), $this->lockoutSeconds);
        }

        return $pairHits >= $this->pairMax;
    }

    /**
     * A correct password forgives this person's own misses only; the
     * account-wide and per-IP counts run out by themselves.
     */
    public function clear(string $identifier, string $ip): void
    {
        RateLimiter::clear($this->pairKey($identifier, $ip));
    }

    /**
     * For flows that prove ownership more strongly than a password does (a
     * reset link). Pair keys cannot be listed, so a new epoch retires them.
     */
    public function clearForAccount(string $identifier): void
    {
        RateLimiter::clear($this->accountKey($identifier));
        Cache::put($this->epochKey($identifier), Str::random(8), $this->lockoutSeconds);
    }

    private function pairKey(string $identifier, string $ip): string
    {
        $epoch = Cache::get($this->epochKey($identifier), '0');

        return $this->scope . ':pair:' . $this->hash($identifier) . ':' . $epoch . '|' . $ip;
    }

    private function accountKey(string $identifier): string
    {
        return $this->scope . ':account:' . $this->hash($identifier);
    }

    private function ipKey(string $ip): string
    {
        return $this->scope . ':ip:' . $ip;
    }

    private function epochKey(string $identifier): string
    {
        return $this->scope . ':epoch:' . $this->hash($identifier);
    }

    private function hash(string $identifier): string
    {
        // Hashed so every spelling of the address shares one key.
        return hash('sha256', IdentifierNormalizer::normalize($identifier));
    }
}
