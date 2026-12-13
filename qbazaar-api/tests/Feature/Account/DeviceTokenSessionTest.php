<?php

declare(strict_types=1);

use App\Models\DeviceToken;
use App\Models\RefreshToken;
use App\Models\User;
use App\Services\Auth\RefreshTokenService;
use App\Services\Auth\TokenPair;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

uses(RefreshDatabase::class);

/**
 * A device token follows the session (refresh token) that registered it:
 * when that session ends, its devices stop receiving pushes.
 */
beforeEach(function (): void {
    Cache::flush();
    $this->user = User::factory()->create(['password' => Hash::make('OldStr0ng!Pass')]);
});

function pushSession(User $user): TokenPair
{
    return app(RefreshTokenService::class)->issue($user);
}

/** Registers a device as the session's own request would, and returns it. */
function registerDeviceFrom(TokenPair $session, string $token, string $platform = 'android'): DeviceToken
{
    // Each session is its own bearer: drop the user the guard cached for the previous one.
    app('auth')->forgetGuards();

    postJson('/api/v1/account/device-tokens', ['token' => $token, 'platform' => $platform], ['Authorization' => 'Bearer ' . $session->accessToken])
        ->assertCreated();

    return DeviceToken::query()->where('token', $token)->sole();
}

function refreshRowOf(TokenPair $session): RefreshToken
{
    return RefreshToken::query()->findOrFail(strtolower(substr($session->refreshToken, 3, 26)));
}

it('links a registered device to the session that registered it', function (): void {
    $session = pushSession($this->user);

    $device = registerDeviceFrom($session, 'android-token-1');

    expect($device->refresh_token_id)->toBe(refreshRowOf($session)->id);
});

it('keeps the link when the session rotates', function (): void {
    $session = pushSession($this->user);
    $device = registerDeviceFrom($session, 'android-token-1');

    $rotated = postJson('/api/v1/auth/refresh', ['refresh_token' => $session->refreshToken])->assertOk();

    $next = RefreshToken::query()->whereNull('used_at')->sole();
    expect($device->fresh()->refresh_token_id)->toBe($next->id)
        ->and($rotated->json('data.tokens.refresh_token'))->toStartWith('rt_' . $next->id);
});

it('drops the devices of a session that signs out, and only those', function (): void {
    $leaving = pushSession($this->user);
    $staying = pushSession($this->user);
    $leavingDevice = registerDeviceFrom($leaving, 'android-leaving');
    $stayingDevice = registerDeviceFrom($staying, 'android-staying');
    $unlinked = DeviceToken::factory()->create(['user_id' => $this->user->id]);

    app('auth')->forgetGuards();
    postJson('/api/v1/auth/logout', [], ['Authorization' => 'Bearer ' . $leaving->accessToken])->assertNoContent();

    expect(DeviceToken::query()->whereKey($leavingDevice->id)->exists())->toBeFalse()
        ->and(DeviceToken::query()->whereKey($stayingDevice->id)->exists())->toBeTrue()
        ->and(DeviceToken::query()->whereKey($unlinked->id)->exists())->toBeTrue();
});

it('drops the devices of a session revoked from the sessions list', function (): void {
    $current = pushSession($this->user);
    $other = pushSession($this->user);
    $otherDevice = registerDeviceFrom($other, 'android-other');
    $currentDevice = registerDeviceFrom($current, 'android-current');
    $otherAccessToken = PersonalAccessToken::findToken($other->accessToken);

    app('auth')->forgetGuards();
    deleteJson("/api/v1/account/sessions/{$otherAccessToken?->getKey()}", [], ['Authorization' => 'Bearer ' . $current->accessToken])
        ->assertNoContent();

    expect(DeviceToken::query()->whereKey($otherDevice->id)->exists())->toBeFalse()
        ->and(DeviceToken::query()->whereKey($currentDevice->id)->exists())->toBeTrue();
});

it('drops every session device when a used refresh token is replayed', function (): void {
    $session = pushSession($this->user);
    $device = registerDeviceFrom($session, 'android-replayed');
    $unlinked = DeviceToken::factory()->create(['user_id' => $this->user->id]);

    postJson('/api/v1/auth/refresh', ['refresh_token' => $session->refreshToken])->assertOk();
    $this->travel(31)->seconds();
    postJson('/api/v1/auth/refresh', ['refresh_token' => $session->refreshToken])->assertStatus(401);

    expect(DeviceToken::query()->whereKey($device->id)->exists())->toBeFalse()
        ->and(DeviceToken::query()->whereKey($unlinked->id)->exists())->toBeTrue();
});

it('drops the devices of a session whose refresh token is pruned', function (): void {
    $session = pushSession($this->user);
    $device = registerDeviceFrom($session, 'android-pruned');

    refreshRowOf($session)->delete();

    expect(DeviceToken::query()->whereKey($device->id)->exists())->toBeFalse();
});

it('keeps the session that changes the password signed in and burns the others', function (): void {
    $current = pushSession($this->user);
    $other = pushSession($this->user);
    $currentDevice = registerDeviceFrom($current, 'android-current');
    $otherDevice = registerDeviceFrom($other, 'android-other');

    app('auth')->forgetGuards();
    putJson('/api/v1/account/password', [
        'current_password' => 'OldStr0ng!Pass',
        'password' => 'NewStr0ng!Pass#1',
        'password_confirmation' => 'NewStr0ng!Pass#1',
    ], ['Authorization' => 'Bearer ' . $current->accessToken])->assertNoContent();

    expect(refreshRowOf($current)->fresh()?->used_at)->toBeNull()
        ->and(refreshRowOf($other)->fresh()?->used_at)->not->toBeNull()
        ->and(PersonalAccessToken::findToken($other->accessToken))->toBeNull()
        ->and(DeviceToken::query()->whereKey($currentDevice->id)->exists())->toBeTrue()
        ->and(DeviceToken::query()->whereKey($otherDevice->id)->exists())->toBeFalse();

    // The device that made the change keeps refreshing past its access token's lifetime.
    postJson('/api/v1/auth/refresh', ['refresh_token' => $current->refreshToken])->assertOk();
    postJson('/api/v1/auth/refresh', ['refresh_token' => $other->refreshToken])->assertStatus(401);
});

it('drops every session device when all sessions are burnt (password reset, deactivation)', function (): void {
    $session = pushSession($this->user);
    $device = registerDeviceFrom($session, 'android-reset');

    app(RefreshTokenService::class)->burnAllForUser($this->user);

    expect(refreshRowOf($session)->fresh()?->used_at)->not->toBeNull()
        ->and(DeviceToken::query()->whereKey($device->id)->exists())->toBeFalse();
});
