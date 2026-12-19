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
    config(['services.google.client_ids' => '', 'services.apple.client_ids' => '']);
    $this->admin = User::factory()->create();
});

function storeSocialSetting(IntegrationSetting $setting, string $value, User $admin): void
{
    app(IntegrationSettings::class)->put($setting, $value, $admin);
}

it('hides every social sign-in when nothing is configured', function (): void {
    getJson('/api/v1/settings/public')
        ->assertOk()
        ->assertJsonPath('data.auth.google', false)
        ->assertJsonPath('data.auth.apple', false)
        ->assertJsonPath('data.auth.facebook', false);
});

it('turns Google on once its client id is stored', function (): void {
    storeSocialSetting(IntegrationSetting::GOOGLE_CLIENT_ID, 'web-client.apps.googleusercontent.com', $this->admin);
    app(IntegrationConfigApplier::class)->apply();

    getJson('/api/v1/settings/public')
        ->assertJsonPath('data.auth.google', true)
        ->assertJsonPath('data.auth.apple', false)
        ->assertJsonPath('data.auth.facebook', false);
});

it('keeps a provider off when only its unrelated fields are set', function (): void {
    storeSocialSetting(IntegrationSetting::APPLE_TEAM_ID, 'TEAM123456', $this->admin);
    storeSocialSetting(IntegrationSetting::GOOGLE_CLIENT_SECRET, 'google-secret-value', $this->admin);
    storeSocialSetting(IntegrationSetting::APPLE_KEY_ID, 'FAKEKEYID1', $this->admin);
    storeSocialSetting(IntegrationSetting::APPLE_PRIVATE_KEY, "-----BEGIN PRIVATE KEY-----\nFAKE-NOT-A-REAL-KEY\n-----END PRIVATE KEY-----", $this->admin);
    app(IntegrationConfigApplier::class)->apply();

    getJson('/api/v1/settings/public')
        ->assertJsonPath('data.auth.google', false)
        ->assertJsonPath('data.auth.apple', false);
});

it('honours the env fallback client ids', function (): void {
    config(['services.apple.client_ids' => 'qa.qbazaar.app']);

    getJson('/api/v1/settings/public')
        ->assertJsonPath('data.auth.apple', true)
        ->assertJsonPath('data.auth.google', false);
});

it('never lets Facebook turn on', function (): void {
    config(['services.google.client_ids' => 'a', 'services.apple.client_ids' => 'b']);

    getJson('/api/v1/settings/public')->assertJsonPath('data.auth.facebook', false);
});

it('exposes booleans only, never ids or secrets', function (): void {
    storeSocialSetting(IntegrationSetting::GOOGLE_CLIENT_ID, 'leaky-client-id.apps.googleusercontent.com', $this->admin);
    storeSocialSetting(IntegrationSetting::GOOGLE_CLIENT_SECRET, 'leaky-google-secret', $this->admin);
    storeSocialSetting(IntegrationSetting::APPLE_SERVICE_ID, 'leaky.apple.service', $this->admin);
    app(IntegrationConfigApplier::class)->apply();

    $response = getJson('/api/v1/settings/public')->assertOk();

    expect($response->json('data.auth'))->toBe(['google' => true, 'apple' => true, 'facebook' => false]);
    expect($response->getContent())->not->toContain('leaky');
});
