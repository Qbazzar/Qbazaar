<?php

declare(strict_types=1);

namespace App\Services\Auth\Social;

use App\Enums\SocialProvider;
use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\Encrypter;
use Throwable;

/**
 * A short-lived, encrypted, single-use stand-in for a verified social
 * identity. A Google code or an Apple token cannot be sent twice, so the
 * answer that asks a new person for their details carries a ticket instead,
 * and the completing call redeems it. The ticket is bound to its provider
 * and is spent only when the account was created (see consume), so a
 * rejected phone number does not burn it.
 */
class SocialSignUpTicket
{
    private const int TTL_SECONDS = 600;

    public function __construct(
        private readonly Encrypter $encrypter,
        private readonly Cache $cache,
    ) {}

    public function issue(SocialIdentity $identity): string
    {
        $id = bin2hex(random_bytes(16));
        $this->cache->put($this->key($id), true, self::TTL_SECONDS);

        return $this->encrypter->encryptString((string) json_encode([
            'p' => $identity->provider->value,
            's' => $identity->subject,
            'e' => $identity->email,
            'n' => $identity->name,
            'j' => $id,
            'x' => time() + self::TTL_SECONDS,
        ]));
    }

    /**
     * @throws DomainException AUTH_013 for a forged, expired, spent or foreign ticket
     */
    public function redeem(SocialProvider $provider, string $ticket): SocialIdentity
    {
        $claims = $this->open($ticket);

        $valid = ($claims['p'] ?? null) === $provider->value
            && is_string($claims['s'] ?? null) && is_string($claims['e'] ?? null) && is_string($claims['j'] ?? null)
            && is_int($claims['x'] ?? null) && $claims['x'] >= time()
            && $this->cache->has($this->key($claims['j']));

        if (! $valid) {
            throw new DomainException(ErrorCode::AUTH_SOCIAL_TOKEN_INVALID);
        }

        $name = $claims['n'] ?? null;

        return (new SocialIdentity($provider, $claims['s'], $claims['e'], is_string($name) ? $name : null))
            ->withTicketId($claims['j']);
    }

    public function consume(string $ticketId): void
    {
        $this->cache->forget($this->key($ticketId));
    }

    /**
     * @return array<string, mixed>
     */
    private function open(string $ticket): array
    {
        try {
            $decoded = json_decode($this->encrypter->decryptString($ticket), true);
        } catch (DecryptException|Throwable) {
            throw new DomainException(ErrorCode::AUTH_SOCIAL_TOKEN_INVALID);
        }

        return is_array($decoded) ? $decoded : [];
    }

    private function key(string $id): string
    {
        return 'auth:social-ticket:' . $id;
    }
}
