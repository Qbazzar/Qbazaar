<?php

declare(strict_types=1);

namespace App\Services\Push;

use App\Enums\DevicePlatform;
use App\Enums\IntegrationSetting;
use Illuminate\Contracts\Config\Repository;

/**
 * Which push providers have credentials. Both are filled in Admin →
 * Integrations (Push tab) and overlaid on config at boot; a provider without
 * credentials is skipped, never an error.
 */
class PushConfiguration
{
    public function __construct(private readonly Repository $config) {}

    /**
     * True when kreait can authenticate: the default firebase project has
     * inline JSON credentials, or a credentials file that exists on disk.
     * Mirrors FirebaseProjectManager's resolution rules, so the Messaging
     * client (which throws at resolve time without credentials) is only
     * built when it can work.
     */
    public function fcmConfigured(): bool
    {
        $project = (string) $this->config->get('firebase.default', 'app');
        $credentials = $this->config->get('firebase.projects.' . $project . '.credentials');

        if (is_array($credentials)) {
            $credentials = $credentials['file'] ?? null;
        }

        if (! is_string($credentials) || $credentials === '') {
            return false;
        }

        if (str_starts_with($credentials, '{')) {
            return true;
        }

        $isAbsolute = str_starts_with($credentials, '/') || str_contains($credentials, ':\\');

        return is_file($isAbsolute ? $credentials : base_path($credentials));
    }

    public function apnsConfigured(): bool
    {
        foreach (['key_id', 'team_id', 'private_key', 'topic'] as $key) {
            if ($this->apns($key) === '') {
                return false;
            }
        }

        return in_array($this->apns('environment'), IntegrationSetting::APNS_ENVIRONMENTS, true);
    }

    /**
     * Platforms a push can reach right now.
     *
     * @return list<string>
     */
    public function platforms(): array
    {
        return array_values(array_map(
            static fn (DevicePlatform $platform): string => $platform->value,
            array_filter(DevicePlatform::cases(), fn (DevicePlatform $platform): bool => $this->reaches($platform)),
        ));
    }

    public function reaches(DevicePlatform $platform): bool
    {
        return $platform === DevicePlatform::IOS ? $this->apnsConfigured() : $this->fcmConfigured();
    }

    public function apns(string $key): string
    {
        $value = $this->config->get('services.apns.' . $key);
        $value = is_scalar($value) ? trim((string) $value) : '';

        // A key kept in .env arrives with escaped newlines; PEM needs real ones.
        return $key === 'private_key' ? str_replace('\n', "\n", $value) : $value;
    }
}
