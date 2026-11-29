<?php

declare(strict_types=1);

namespace App\Services\Push\Apns;

use App\Services\Push\PushConfiguration;
use Firebase\JWT\JWT;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * The provider token (ES256 JWT signed with the .p8 key) APNs authenticates
 * every request with.
 *
 * APNs accepts one for up to an hour and answers TooManyProviderTokenUpdates
 * when a provider signs new ones too often, so a single token is shared by
 * every worker through the cache and replaced after 50 minutes.
 */
class ApnsTokenProvider
{
    private const int LIFETIME_SECONDS = 50 * 60;

    public function __construct(
        private readonly PushConfiguration $configuration,
        private readonly Cache $cache,
    ) {}

    public function token(): string
    {
        $token = $this->cache->remember($this->cacheKey(), self::LIFETIME_SECONDS, fn (): string => $this->sign());

        return is_string($token) ? $token : $this->sign();
    }

    /** After APNs rejected the cached token as expired or invalid. */
    public function forget(): void
    {
        $this->cache->forget($this->cacheKey());
    }

    private function sign(): string
    {
        return JWT::encode(
            ['iss' => $this->configuration->apns('team_id'), 'iat' => time()],
            $this->configuration->apns('private_key'),
            'ES256',
            $this->configuration->apns('key_id'),
        );
    }

    /** A new key or team is a new cache entry, so a credential change applies at once. */
    private function cacheKey(): string
    {
        return 'push:apns:jwt:' . hash('sha256', implode('|', [
            $this->configuration->apns('key_id'),
            $this->configuration->apns('team_id'),
            $this->configuration->apns('private_key'),
        ]));
    }
}
