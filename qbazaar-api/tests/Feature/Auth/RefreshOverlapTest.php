<?php

declare(strict_types=1);

use App\Enums\UserStatus;
use App\Exceptions\DomainException;
use App\Models\RefreshToken;
use App\Models\User;
use App\Services\Auth\RefreshTokenService;
use App\Services\Auth\RotatedTokenWindow;
use App\Services\Auth\TokenPair;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\PersonalAccessToken;

use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Cache::flush();
    $this->user = User::factory()->create();
    $this->chrome = ['User-Agent' => 'Mozilla/5.0 (X11) AppleWebKit/537.36 Chrome/120.0 Safari/537.36'];
    $this->firefox = ['User-Agent' => 'Mozilla/5.0 (X11; Linux) Gecko/20100101 Firefox/121.0'];
    $this->service = app(RefreshTokenService::class);
    $this->newSession = fn (): TokenPair => $this->service->issue($this->user);
    $this->refreshWith = fn (string $raw, ?array $headers = null) => postJson(
        '/api/v1/auth/refresh',
        ['refresh_token' => $raw],
        $headers ?? $this->chrome,
    );
    $this->liveRows = fn (): int => RefreshToken::query()->where('user_id', $this->user->id)->whereNull('used_at')->count();
});

it('gives the same pair back when the same token is presented twice inside the window', function (): void {
    $other = ($this->newSession)();
    $first = ($this->newSession)();

    $a = ($this->refreshWith)($first->refreshToken)->assertOk()->json('data.tokens');
    $b = ($this->refreshWith)($first->refreshToken)->assertOk()->json('data.tokens');

    expect($b['refresh_token'])->toBe($a['refresh_token'])
        ->and($b['access_token'])->toBe($a['access_token']);
    // Two sessions plus the one rotation: no extra rows for the repeat.
    expect(RefreshToken::query()->count())->toBe(3)
        ->and(PersonalAccessToken::query()->count())->toBe(2)
        ->and(RefreshToken::query()->where('user_id', $this->user->id)->whereNull('used_at')->count())->toBe(2);
    ($this->refreshWith)($other->refreshToken)->assertOk();
});

it('follows two quick rotations to the newest pair', function (): void {
    $first = ($this->newSession)();

    $second = ($this->refreshWith)($first->refreshToken)->assertOk()->json('data.tokens');
    $third = ($this->refreshWith)($second['refresh_token'])->assertOk()->json('data.tokens');

    $again = ($this->refreshWith)($first->refreshToken)->assertOk()->json('data.tokens');

    expect($again['refresh_token'])->toBe($third['refresh_token'])
        ->and(($this->liveRows)())->toBe(1);
});

it('hands nothing back after the session was logged out', function (): void {
    $other = ($this->newSession)();
    $first = ($this->newSession)();
    $rotated = ($this->refreshWith)($first->refreshToken)->assertOk()->json('data.tokens');

    postJson('/api/v1/auth/logout', ['refresh_token' => $rotated['refresh_token']], ['Authorization' => 'Bearer ' . $rotated['access_token']])
        ->assertNoContent();

    ($this->refreshWith)($first->refreshToken)->assertUnauthorized()->assertJsonPath('error.code', 'AUTH_010');
    // Ended on purpose, not stolen: the other session stays.
    ($this->refreshWith)($other->refreshToken)->assertOk();
});

it('hands nothing back after every session was ended', function (): void {
    $first = ($this->newSession)();
    ($this->refreshWith)($first->refreshToken)->assertOk();

    $this->service->revokeAllSessions($this->user);

    ($this->refreshWith)($first->refreshToken)->assertUnauthorized()->assertJsonPath('error.code', 'AUTH_010');
});

it('hands nothing back after a password reset burnt the sessions', function (): void {
    $first = ($this->newSession)();
    ($this->refreshWith)($first->refreshToken)->assertOk();

    $this->service->burnAllForUser($this->user);

    ($this->refreshWith)($first->refreshToken)->assertUnauthorized();
});

it('hands nothing back after a password change burnt the other sessions', function (): void {
    $first = ($this->newSession)();
    $keeper = ($this->newSession)();
    ($this->refreshWith)($first->refreshToken)->assertOk();

    $this->service->burnOtherSessions($this->user, PersonalAccessToken::findToken($keeper->accessToken));

    ($this->refreshWith)($first->refreshToken)->assertUnauthorized();
});

it('hands nothing back to a suspended user', function (): void {
    $first = ($this->newSession)();
    ($this->refreshWith)($first->refreshToken)->assertOk();

    $this->user->forceFill(['status' => UserStatus::SUSPENDED->value])->save();

    ($this->refreshWith)($first->refreshToken)->assertUnauthorized();
});

it('treats another client inside the window as a replay', function (): void {
    $other = ($this->newSession)();
    $first = ($this->newSession)();
    ($this->refreshWith)($first->refreshToken)->assertOk();

    ($this->refreshWith)($first->refreshToken, $this->firefox)->assertUnauthorized()->assertJsonPath('error.code', 'AUTH_010');

    expect(($this->liveRows)())->toBe(0);
    ($this->refreshWith)($other->refreshToken)->assertUnauthorized();
});

it('still burns every session when a used token comes back after the window', function (): void {
    $other = ($this->newSession)();
    $first = ($this->newSession)();
    ($this->refreshWith)($first->refreshToken)->assertOk();

    $this->travel(31)->seconds();

    ($this->refreshWith)($first->refreshToken)->assertUnauthorized()->assertJsonPath('error.code', 'AUTH_010');
    expect(($this->liveRows)())->toBe(0);
});

it('waits for a held lock and then rotates', function (): void {
    $first = ($this->newSession)();
    $row = RefreshToken::query()->where('user_id', $this->user->id)->firstOrFail();
    expect(Cache::lock('refresh:' . $row->id, 1)->get())->toBeTrue();

    ($this->refreshWith)($first->refreshToken)->assertOk();
});

it('answers a retryable error, not 401, when the lock stays held', function (): void {
    config(['qbazaar.auth.refresh_lock_wait_seconds' => 1]);
    $first = ($this->newSession)();
    $row = RefreshToken::query()->where('user_id', $this->user->id)->firstOrFail();
    expect(Cache::lock('refresh:' . $row->id, 30)->get())->toBeTrue();

    ($this->refreshWith)($first->refreshToken)->assertStatus(429)->assertJsonPath('error.code', 'AUTH_006');

    expect(($this->liveRows)())->toBe(1);
});

it('keeps the pair encrypted in the cache', function (): void {
    $first = ($this->newSession)();
    $row = RefreshToken::query()->where('user_id', $this->user->id)->firstOrFail();
    $pair = ($this->refreshWith)($first->refreshToken)->assertOk()->json('data.tokens');

    $stored = Cache::get('refresh:rotated:' . $row->id);

    expect($stored)->toBeString()
        ->and($stored)->not->toContain($pair['refresh_token'])
        ->and($stored)->not->toContain($pair['access_token']);
});

it('revokes everything when the live successor has no fingerprint stored', function (): void {
    $first = ($this->newSession)();
    ($this->refreshWith)($first->refreshToken)->assertOk();
    RefreshToken::query()->whereNull('used_at')->update(['device_fingerprint' => null]);

    ($this->refreshWith)($first->refreshToken)->assertUnauthorized();

    expect(($this->liveRows)())->toBe(0);
});

it('revokes everything when the repeated request has no fingerprint', function (): void {
    $first = ($this->newSession)();
    ($this->refreshWith)($first->refreshToken)->assertOk();

    expect(fn () => $this->service->rotate($first->refreshToken, null))->toThrow(DomainException::class);

    expect(($this->liveRows)())->toBe(0);
});

it('revokes everything for the same browser label but another device id', function (): void {
    $first = ($this->newSession)();
    ($this->refreshWith)($first->refreshToken, $this->chrome + ['X-Device-Id' => 'device-aaaaaaaaaaaaaaaa'])->assertOk();

    ($this->refreshWith)($first->refreshToken, $this->chrome + ['X-Device-Id' => 'device-bbbbbbbbbbbbbbbb'])->assertUnauthorized();

    expect(($this->liveRows)())->toBe(0);
});

it('gives the pair to the same device id coming from another address', function (): void {
    $first = ($this->newSession)();
    $headers = $this->chrome + ['X-Device-Id' => 'device-aaaaaaaaaaaaaaaa'];
    $a = ($this->refreshWith)($first->refreshToken, $headers)->assertOk()->json('data.tokens');

    $b = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
        ->postJson('/api/v1/auth/refresh', ['refresh_token' => $first->refreshToken], $headers)
        ->assertOk()->json('data.tokens');

    expect($b['refresh_token'])->toBe($a['refresh_token']);
});

it('hands nothing back after that one device was signed out inside the window', function (): void {
    $other = ($this->newSession)();
    $first = ($this->newSession)();
    $rotated = ($this->refreshWith)($first->refreshToken)->assertOk()->json('data.tokens');

    $this->service->revokeSession(PersonalAccessToken::findToken($rotated['access_token']));

    ($this->refreshWith)($first->refreshToken)->assertUnauthorized();
    ($this->refreshWith)($other->refreshToken)->assertOk();
});

it('hands nothing back to a deactivated or deleted account', function (): void {
    $first = ($this->newSession)();
    ($this->refreshWith)($first->refreshToken)->assertOk();
    $this->user->forceFill(['status' => UserStatus::DEACTIVATED->value])->save();
    ($this->refreshWith)($first->refreshToken)->assertUnauthorized();

    $second = User::factory()->create();
    $pair = $this->service->issue($second);
    ($this->refreshWith)($pair->refreshToken)->assertOk();
    $second->delete();
    ($this->refreshWith)($pair->refreshToken)->assertUnauthorized();
});

it('stops following rotations after the chain limit', function (): void {
    $first = ($this->newSession)();
    $raw = $first->refreshToken;
    foreach (range(1, 4) as $ignored) {
        $raw = ($this->refreshWith)($raw)->assertOk()->json('data.tokens.refresh_token');
    }

    ($this->refreshWith)($first->refreshToken)->assertUnauthorized();

    // Not a theft: the live session is not burnt.
    expect(($this->liveRows)())->toBe(1);
});

it('still returns the new pair when the cache write fails', function (): void {
    $first = ($this->newSession)();
    $this->mock(RotatedTokenWindow::class, fn ($mock) => $mock->shouldReceive('remember')->andThrow(new RuntimeException('cache down')));

    ($this->refreshWith)($first->refreshToken)->assertOk()->assertJsonStructure(['data' => ['tokens' => ['refresh_token']]]);
});

it('hands nothing back when the cached entry cannot be read', function (): void {
    $first = ($this->newSession)();
    $row = RefreshToken::query()->where('user_id', $this->user->id)->firstOrFail();
    ($this->refreshWith)($first->refreshToken)->assertOk();
    Cache::put('refresh:rotated:' . $row->id, 'not-a-sealed-value', 30);

    ($this->refreshWith)($first->refreshToken)->assertUnauthorized();

    expect(($this->liveRows)())->toBe(0);
});
