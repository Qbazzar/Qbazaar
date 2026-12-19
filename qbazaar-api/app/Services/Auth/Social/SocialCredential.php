<?php

declare(strict_types=1);

namespace App\Services\Auth\Social;

/**
 * What a client sent to prove a social identity: exactly one of an id_token
 * (Google / Apple), a Google authorization code, a Facebook access token, or
 * the sign-up ticket a previous AUTH_011 answer handed out. `client` is `web`
 * for the browser flow, which must always prove a nonce for Apple.
 */
final readonly class SocialCredential
{
    public function __construct(
        public ?string $idToken = null,
        public ?string $code = null,
        public ?string $accessToken = null,
        public ?string $ticket = null,
        public ?string $nonce = null,
        public ?string $name = null,
        public ?string $client = null,
    ) {}
}
