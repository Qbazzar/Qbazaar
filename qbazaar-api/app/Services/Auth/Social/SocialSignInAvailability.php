<?php

declare(strict_types=1);

namespace App\Services\Auth\Social;

/**
 * Which social sign-in buttons the web may show, and the public identifiers
 * its SDKs start with. A provider is on exactly when everything its web flow
 * needs is configured (admin Integration fields or the env fallback, both
 * already merged into config):
 *
 *  - Google: web client id and client secret (the code flow trades the code
 *    for an id_token server-side)
 *  - Apple: the Services ID
 *  - Facebook: app id and app secret (the Graph check needs both)
 *
 * Only booleans and the public identifiers leave this class, never a secret.
 */
class SocialSignInAvailability
{
    /**
     * @return array{google: bool, apple: bool, facebook: bool}
     */
    public function flags(): array
    {
        return [
            'google' => $this->googleClientId() !== null,
            'apple' => $this->appleServiceId() !== null,
            'facebook' => $this->facebookAppId() !== null,
        ];
    }

    /**
     * @return array{google_client_id: string|null, apple_service_id: string|null, facebook_app_id: string|null}
     */
    public function publicIds(): array
    {
        return [
            'google_client_id' => $this->googleClientId(),
            'apple_service_id' => $this->appleServiceId(),
            'facebook_app_id' => $this->facebookAppId(),
        ];
    }

    /**
     * @return array{google: bool, apple: bool, facebook: bool}
     */
    public static function none(): array
    {
        return ['google' => false, 'apple' => false, 'facebook' => false];
    }

    /**
     * @return array{google_client_id: null, apple_service_id: null, facebook_app_id: null}
     */
    public static function noIds(): array
    {
        return ['google_client_id' => null, 'apple_service_id' => null, 'facebook_app_id' => null];
    }

    private function googleClientId(): ?string
    {
        return $this->filled('services.google.client_secret') ? $this->value('services.google.web_client_id') : null;
    }

    private function appleServiceId(): ?string
    {
        return $this->value('services.apple.web_service_id');
    }

    private function facebookAppId(): ?string
    {
        return $this->filled('services.facebook.app_secret') ? $this->value('services.facebook.app_id') : null;
    }

    private function value(string $key): ?string
    {
        $value = config($key);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function filled(string $key): bool
    {
        return $this->value($key) !== null;
    }
}
