<?php

declare(strict_types=1);

namespace App\Services\Auth\Social;

use App\Enums\SocialProvider;

/**
 * The bound SocialTokenVerifier: Google and Apple id_tokens go to the JWKS
 * verifier, a Facebook access token to the Graph verifier.
 */
final class ProviderRoutingTokenVerifier implements SocialTokenVerifier
{
    public function __construct(
        private readonly JwksSocialTokenVerifier $jwks,
        private readonly FacebookGraphVerifier $facebook,
    ) {}

    public function verify(SocialProvider $provider, string $idToken): SocialIdentity
    {
        return match ($provider) {
            SocialProvider::FACEBOOK => $this->facebook->verify($provider, $idToken),
            SocialProvider::GOOGLE, SocialProvider::APPLE => $this->jwks->verify($provider, $idToken),
        };
    }
}
