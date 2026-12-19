<?php

declare(strict_types=1);

namespace App\Enums;

use LogicException;

enum SocialProvider: string
{
    case GOOGLE = 'google';
    case APPLE = 'apple';
    case FACEBOOK = 'facebook';

    public function jwksUrl(): string
    {
        return match ($this) {
            self::GOOGLE => 'https://www.googleapis.com/oauth2/v3/certs',
            self::APPLE => 'https://appleid.apple.com/auth/keys',
            self::FACEBOOK => throw new LogicException('Facebook tokens are checked with the Graph API, not a key set.'),
        };
    }

    /**
     * @return list<string>
     */
    public function issuers(): array
    {
        return match ($this) {
            self::GOOGLE => ['https://accounts.google.com', 'accounts.google.com'],
            self::APPLE => ['https://appleid.apple.com'],
            self::FACEBOOK => [],
        };
    }

    /**
     * The OAuth client ids (web, iOS, Android / Services ID, bundle id) whose
     * tokens we accept as the `aud` claim.
     *
     * @return list<string>
     */
    public function clientIds(): array
    {
        if ($this === self::FACEBOOK) {
            return $this->facebookAppIds();
        }

        $configured = (string) config('services.' . $this->value . '.client_ids') . ',' . (string) config('services.' . $this->value . '.' . ($this === self::GOOGLE ? 'web_client_id' : 'web_service_id'));

        return array_values(array_unique(array_filter(array_map('trim', explode(',', $configured)))));
    }

    /**
     * @return list<string>
     */
    private function facebookAppIds(): array
    {
        $appId = config('services.facebook.app_id');
        $secret = config('services.facebook.app_secret');

        return is_string($appId) && $appId !== '' && is_string($secret) && $secret !== '' ? [$appId] : [];
    }
}
