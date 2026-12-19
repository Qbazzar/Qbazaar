<?php

declare(strict_types=1);

namespace App\Services\Auth\Social;

use App\Enums\SocialProvider;

/**
 * Which social sign-in buttons the clients may show. A provider is usable
 * exactly when the verifier can accept its tokens, which needs at least one
 * OAuth client id (the admin Integration field or the env fallback, both
 * already merged into config). Facebook has no sign-in flow, so it is
 * always off. Only booleans leave this class, never an id or a secret.
 */
class SocialSignInAvailability
{
    /**
     * @return array{google: bool, apple: bool, facebook: bool}
     */
    public function flags(): array
    {
        return [
            'google' => SocialProvider::GOOGLE->clientIds() !== [],
            'apple' => SocialProvider::APPLE->clientIds() !== [],
            'facebook' => false,
        ];
    }

    /**
     * @return array{google: bool, apple: bool, facebook: bool}
     */
    public static function none(): array
    {
        return ['google' => false, 'apple' => false, 'facebook' => false];
    }
}
