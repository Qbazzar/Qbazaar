<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Models\RefreshToken;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Keeps the pair a rotation produced for a few seconds, so that the same
 * client presenting the same refresh token twice (a reload that dropped the
 * first response, two tabs opening together) gets the same pair back instead
 * of looking like a stolen token.
 *
 * The pair is stored encrypted under the id of the token it replaced. Before
 * handing it back we make sure the session it belongs to is still alive, so a
 * logout, revoked session or reset inside the window is never undone by it.
 */
class RotatedTokenWindow
{
    /** A refresh whose answer was lost, retried a few times at most. */
    private const MAX_CHAIN_STEPS = 3;

    public function __construct(
        private readonly CacheRepository $cache,
        private readonly Encrypter $encrypter,
    ) {}

    public function remember(string $usedId, string $nextId, TokenPair $pair): void
    {
        $seconds = $this->windowSeconds();

        if ($seconds <= 0) {
            return;
        }

        $payload = json_encode([
            'next_id' => $nextId,
            'access_token' => $pair->accessToken,
            'refresh_token' => $pair->refreshToken,
            'expires_at' => Carbon::now()->getTimestamp() + $pair->expiresIn,
        ], JSON_THROW_ON_ERROR);

        $this->cache->put($this->key($usedId), $this->encrypter->encryptString($payload), $seconds);
    }

    /**
     * The pair to hand back for an already used token, or null when the
     * token is outside its window or presented by another client (a replay).
     *
     * @throws DomainException AUTH_TOKEN_INVALID when the session was ended on purpose
     */
    public function recall(RefreshToken $used, ?string $deviceLabel): ?TokenPair
    {
        $entry = $this->read($used->id);

        for ($step = 0; $entry !== null && $step < self::MAX_CHAIN_STEPS; $step++) {
            $successor = $this->liveSuccessor($entry['next_id']);

            if ($successor === null) {
                break;
            }

            if ($this->isAnotherClient($successor['access'], $deviceLabel)) {
                return null;
            }

            if (! $successor['refresh']->isUsed()) {
                return $this->toPair($entry);
            }

            $entry = $this->read($successor['refresh']->id);
        }

        throw new DomainException(ErrorCode::AUTH_TOKEN_INVALID);
    }

    /**
     * @return array{refresh: RefreshToken, access: PersonalAccessToken}|null
     */
    private function liveSuccessor(string $nextId): ?array
    {
        /** @var RefreshToken|null $refresh */
        $refresh = RefreshToken::query()->find($nextId);

        if ($refresh === null || $refresh->isExpired() || $refresh->personal_access_token_id === null) {
            return null;
        }

        /** @var PersonalAccessToken|null $access */
        $access = PersonalAccessToken::query()->find($refresh->personal_access_token_id);

        return $access === null ? null : ['refresh' => $refresh, 'access' => $access];
    }

    // The IP is left out on purpose: mobile networks change it between two tries.
    private function isAnotherClient(PersonalAccessToken $access, ?string $deviceLabel): bool
    {
        $stored = $access->getAttribute('device_label');

        return is_string($stored) && $deviceLabel !== null && $stored !== $deviceLabel;
    }

    /**
     * @return array{next_id: string, access_token: string, refresh_token: string, expires_at: int}|null
     */
    private function read(string $usedId): ?array
    {
        $sealed = $this->cache->get($this->key($usedId));

        if (! is_string($sealed)) {
            return null;
        }

        /** @var array{next_id: string, access_token: string, refresh_token: string, expires_at: int} */
        return json_decode($this->encrypter->decryptString($sealed), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param array{access_token: string, refresh_token: string, expires_at: int} $entry
     */
    private function toPair(array $entry): TokenPair
    {
        return new TokenPair(
            accessToken: $entry['access_token'],
            refreshToken: $entry['refresh_token'],
            expiresIn: max(1, $entry['expires_at'] - Carbon::now()->getTimestamp()),
        );
    }

    private function windowSeconds(): int
    {
        return (int) config('qbazaar.auth.refresh_reuse_window_seconds', 30);
    }

    private function key(string $usedId): string
    {
        return 'refresh:rotated:' . $usedId;
    }
}
