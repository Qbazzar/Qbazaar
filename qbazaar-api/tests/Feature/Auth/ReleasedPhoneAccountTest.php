<?php

declare(strict_types=1);

use App\Enums\DeviceCodeChannel;
use App\Models\User;
use App\Services\Account\AccountEraser;
use App\Services\Account\UserDataExporter;
use App\Services\Auth\DeviceChallengeService;
use App\Services\Auth\OtpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Cache::flush();
    Notification::fake();
});

it('rejects a code issued before the number changed hands', function (): void {
    $old = User::factory()->create(['phone' => '+97455444555', 'phone_verified' => false]);
    $oldCode = app(OtpService::class)->issue('+97455444555')->rawCode;

    postJson('/api/v1/auth/register', [
        'full_name' => 'Real Owner',
        'email' => 'owner@example.qa',
        'phone' => '+97455444555',
        'password' => 'Str0ng!Pass',
        'account_type' => 'private',
        'accepted_terms' => true,
    ])->assertCreated();

    postJson('/api/v1/auth/verify-otp', ['phone' => '+97455444555', 'code' => $oldCode])->assertStatus(422);

    expect(User::query()->where('email', 'owner@example.qa')->value('phone_verified'))->toBeFalsy()
        ->and($old->fresh()->phone_verified)->toBeFalse();
});

it('serves an account without a number as an empty string', function (): void {
    $user = User::factory()->create(['phone' => null, 'phone_verified' => false]);
    Sanctum::actingAs($user, ['*']);

    getJson('/api/v1/me')->assertOk()->assertJsonPath('data.phone', '');
});

it('offers no SMS channel and no recipient for an account without a number', function (): void {
    $user = User::factory()->create(['phone' => null, 'phone_verified' => false, 'email_verified' => true]);
    $service = app(DeviceChallengeService::class);

    expect($service->availableChannels($user))->toBe([DeviceCodeChannel::EMAIL])
        ->and($service->recipientFor($user, DeviceCodeChannel::SMS))->toBe('');
});

it('exports and erases an account without a number', function (): void {
    $user = User::factory()->create(['phone' => null]);

    $stream = fopen('php://memory', 'w+');
    app(UserDataExporter::class)->write($stream, $user, 'export-1');
    rewind($stream);
    $exported = json_decode((string) stream_get_contents($stream), true);

    expect($exported['user']['id'])->toBe($user->id);

    app(AccountEraser::class)->erase($user);

    expect(User::withTrashed()->whereKey($user->id)->exists())->toBeFalse();
});
