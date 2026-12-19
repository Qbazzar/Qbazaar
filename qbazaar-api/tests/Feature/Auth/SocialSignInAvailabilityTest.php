<?php

declare(strict_types=1);

use App\Enums\IntegrationSetting;
use App\Models\User;
use App\Services\Settings\IntegrationConfigApplier;
use App\Services\Settings\IntegrationSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\getJson;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config([
        'services.google.web_client_id' => null,
        'services.google.client_secret' => null,
        'services.apple.web_service_id' => null,
        'services.facebook.app_id' => null,
        'services.facebook.app_secret' => null,
    ]);
    $this->admin = User::factory()->create();
});

function storeSocialSetting(IntegrationSetting $setting, string $value, User $admin): void
{
    app(IntegrationSettings::class)->put($setting, $value, $admin);
}

function applyStoredSettings(): void
{
    app(IntegrationConfigApplier::class)->apply();
}

it('hides every social sign-in and ids when nothing is configured', function (): void {
    getJson('/api/v1/settings/public')
        ->assertOk()
        ->assertJsonPath('data.auth', ['google' => false, 'apple' => false, 'facebook' => false])
        ->assertJsonPath('data.auth_ids', ['google_client_id' => null, 'apple_service_id' => null, 'facebook_app_id' => null]);
});

it('needs both the client id and the secret for Google', function (): void {
    storeSocialSetting(IntegrationSetting::GOOGLE_CLIENT_ID, 'web-client.apps.googleusercontent.com', $this->admin);
    applyStoredSettings();

    getJson('/api/v1/settings/public')->assertJsonPath('data.auth.google', false)->assertJsonPath('data.auth_ids.google_client_id', null);

    storeSocialSetting(IntegrationSetting::GOOGLE_CLIENT_SECRET, 'fake-google-secret', $this->admin);
    applyStoredSettings();

    getJson('/api/v1/settings/public')
        ->assertJsonPath('data.auth.google', true)
        ->assertJsonPath('data.auth_ids.google_client_id', 'web-client.apps.googleusercontent.com');
});

it('turns Apple on with just the service id', function (): void {
    storeSocialSetting(IntegrationSetting::APPLE_SERVICE_ID, 'fake.apple.service', $this->admin);
    applyStoredSettings();

    getJson('/api/v1/settings/public')
        ->assertJsonPath('data.auth.apple', true)
        ->assertJsonPath('data.auth_ids.apple_service_id', 'fake.apple.service')
        ->assertJsonPath('data.auth.google', false);
});

it('needs both the app id and the secret for Facebook', function (): void {
    storeSocialSetting(IntegrationSetting::FACEBOOK_APP_ID, '1234567890', $this->admin);
    applyStoredSettings();

    getJson('/api/v1/settings/public')->assertJsonPath('data.auth.facebook', false)->assertJsonPath('data.auth_ids.facebook_app_id', null);

    storeSocialSetting(IntegrationSetting::FACEBOOK_APP_SECRET, 'fake-facebook-secret', $this->admin);
    applyStoredSettings();

    getJson('/api/v1/settings/public')
        ->assertJsonPath('data.auth.facebook', true)
        ->assertJsonPath('data.auth_ids.facebook_app_id', '1234567890');
});

it('keeps a provider off when only unrelated fields are set', function (): void {
    storeSocialSetting(IntegrationSetting::APPLE_TEAM_ID, 'TEAM123456', $this->admin);
    storeSocialSetting(IntegrationSetting::APPLE_KEY_ID, 'FAKEKEYID1', $this->admin);
    storeSocialSetting(IntegrationSetting::APPLE_PRIVATE_KEY, "-----BEGIN PRIVATE KEY-----\nFAKE-NOT-A-REAL-KEY\n-----END PRIVATE KEY-----", $this->admin);
    storeSocialSetting(IntegrationSetting::GOOGLE_CLIENT_SECRET, 'google-secret-value', $this->admin);
    storeSocialSetting(IntegrationSetting::FACEBOOK_APP_SECRET, 'facebook-secret-value', $this->admin);
    applyStoredSettings();

    getJson('/api/v1/settings/public')->assertJsonPath('data.auth', ['google' => false, 'apple' => false, 'facebook' => false]);
});

it('does not count the mobile client id list as web configuration', function (): void {
    config(['services.google.client_ids' => 'mobile-only', 'services.apple.client_ids' => 'qa.qbazaar.app']);

    getJson('/api/v1/settings/public')->assertJsonPath('data.auth', ['google' => false, 'apple' => false, 'facebook' => false]);
});

it('honours the env fallback values', function (): void {
    config(['services.apple.web_service_id' => 'env.apple.service']);

    getJson('/api/v1/settings/public')->assertJsonPath('data.auth.apple', true);
});

it('exposes public identifiers only, never a secret', function (): void {
    storeSocialSetting(IntegrationSetting::GOOGLE_CLIENT_ID, 'leaky-client-id.apps.googleusercontent.com', $this->admin);
    storeSocialSetting(IntegrationSetting::GOOGLE_CLIENT_SECRET, 'leaky-google-secret', $this->admin);
    storeSocialSetting(IntegrationSetting::APPLE_SERVICE_ID, 'leaky.apple.service', $this->admin);
    storeSocialSetting(IntegrationSetting::APPLE_TEAM_ID, 'LEAKYTEAM1', $this->admin);
    storeSocialSetting(IntegrationSetting::APPLE_KEY_ID, 'LEAKYKEYID', $this->admin);
    storeSocialSetting(IntegrationSetting::APPLE_PRIVATE_KEY, "-----BEGIN PRIVATE KEY-----\nLEAKY-PRIVATE\n-----END PRIVATE KEY-----", $this->admin);
    storeSocialSetting(IntegrationSetting::FACEBOOK_APP_ID, '5550001112', $this->admin);
    storeSocialSetting(IntegrationSetting::FACEBOOK_APP_SECRET, 'leaky-facebook-secret', $this->admin);
    applyStoredSettings();

    $response = getJson('/api/v1/settings/public')->assertOk();

    expect($response->json('data.auth'))->toBe(['google' => true, 'apple' => true, 'facebook' => true]);
    expect($response->json('data.auth_ids'))->toBe([
        'google_client_id' => 'leaky-client-id.apps.googleusercontent.com',
        'apple_service_id' => 'leaky.apple.service',
        'facebook_app_id' => '5550001112',
    ]);
    expect($response->getContent())->not->toContain('leaky-google-secret')
        ->not->toContain('leaky-facebook-secret')
        ->not->toContain('LEAKYTEAM1')
        ->not->toContain('LEAKYKEYID')
        ->not->toContain('LEAKY-PRIVATE');
});
