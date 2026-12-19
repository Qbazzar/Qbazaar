<?php

declare(strict_types=1);

namespace App\Services\Auth\Social;

use App\Enums\SocialProvider;
use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;

/**
 * Turns whatever a client sent into a verified identity: a sign-up ticket is
 * redeemed, a Google code is exchanged first, and everything else goes
 * through the verifier. A nonce the client sent must match the token's; the web Apple flow
 * (`client` = web) must send one, the mobile apps may omit it.
 */
class SocialIdentityResolver
{
    public function __construct(
        private readonly SocialTokenVerifier $verifier,
        private readonly GoogleCodeExchanger $googleCodes,
        private readonly SocialSignUpTicket $tickets,
    ) {}

    /**
     * @throws DomainException
     */
    public function resolve(SocialProvider $provider, SocialCredential $credential): SocialIdentity
    {
        if ($credential->ticket !== null) {
            return $this->tickets->redeem($provider, $credential->ticket)->withName($credential->name);
        }

        $token = $this->tokenFor($provider, $credential);
        $identity = $this->verifier->verify($provider, $token);
        $this->assertNonce($identity, $credential->nonce, $provider === SocialProvider::APPLE && $credential->client === 'web');

        return $identity->withName($credential->name);
    }

    private function tokenFor(SocialProvider $provider, SocialCredential $credential): string
    {
        $token = match (true) {
            $provider === SocialProvider::GOOGLE && $credential->code !== null => $this->googleCodes->exchange($credential->code),
            $provider === SocialProvider::FACEBOOK => $credential->accessToken,
            default => $credential->idToken,
        };

        return $token ?? throw new DomainException(ErrorCode::AUTH_SOCIAL_TOKEN_INVALID);
    }

    private function assertNonce(SocialIdentity $identity, ?string $sent, bool $required): void
    {
        if ($sent === null) {
            if ($required) {
                throw new DomainException(ErrorCode::AUTH_SOCIAL_TOKEN_INVALID);
            }

            return;
        }

        $claim = $identity->nonce;
        $matches = $claim !== null && (hash_equals($sent, $claim) || hash_equals(hash('sha256', $sent), $claim));

        if (! $matches) {
            throw new DomainException(ErrorCode::AUTH_SOCIAL_TOKEN_INVALID);
        }
    }
}
