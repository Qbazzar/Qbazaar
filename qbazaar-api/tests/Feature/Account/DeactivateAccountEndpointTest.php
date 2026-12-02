<?php

declare(strict_types=1);

use App\Enums\UserStatus;
use App\Models\DeviceToken;
use App\Models\RefreshToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\postJson;

use Tests\Concerns\RequestsReauthCodes;

uses(RefreshDatabase::class, RequestsReauthCodes::class);

beforeEach(function (): void {
    $this->user = User::factory()->create([
        'password' => Hash::make('Str0ng!Pass1'),
    ]);
    Sanctum::actingAs($this->user, ['*']);
});

it('flips status to DEACTIVATED, burns refresh tokens, and revokes PATs', function (): void {
    $refresh = RefreshToken::query()->create([
        'id' => strtolower((string) Str::ulid()),
        'user_id' => $this->user->id,
        'token_hash' => Hash::make('some_old_token'),
        'expires_at' => now()->addDays(30),
    ]);

    postJson('/api/v1/account/deactivate', [
        'password' => 'Str0ng!Pass1',
        'reason' => 'Taking a break',
    ])->assertNoContent();

    $fresh = $this->user->fresh();
    expect($fresh)->not->toBeNull();
    expect($fresh->status)->toBe(UserStatus::DEACTIVATED);

    expect($refresh->fresh()->used_at)->not->toBeNull();
    expect($this->user->tokens()->count())->toBe(0);
});

it('rejects when the password is wrong with USER_005', function (): void {
    postJson('/api/v1/account/deactivate', [
        'password' => 'WrongPass!1',
    ])
        ->assertStatus(422)
        ->assertJson(
            fn ($json) => $json
                ->where('error.code', 'USER_005')
                ->etc(),
        );

    expect($this->user->fresh()->status)->toBe(UserStatus::ACTIVE);
});

it('rejects unauthenticated requests', function (): void {
    $this->refreshApplication();

    postJson('/api/v1/account/deactivate', [
        'password' => 'Str0ng!Pass1',
    ])->assertStatus(401);
});

it('deactivates with the emailed code instead of the password', function (): void {
    Notification::fake();
    $code = $this->requestReauthCode($this->user);

    postJson('/api/v1/account/deactivate', ['reauth_code' => $code])->assertNoContent();

    expect($this->user->fresh()->status)->toBe(UserStatus::DEACTIVATED);
});

it('deactivates an account without a password with the code, signing every device out', function (): void {
    Notification::fake();
    $passwordless = User::factory()->create(['password' => null]);
    DeviceToken::factory()->create(['user_id' => $passwordless->id]);
    $passwordless->createToken('phone');
    Sanctum::actingAs($passwordless, ['*']);
    $code = $this->requestReauthCode($passwordless);

    postJson('/api/v1/account/deactivate', ['reauth_code' => $code, 'reason' => 'Taking a break'])->assertNoContent();

    expect($passwordless->fresh()->status)->toBe(UserStatus::DEACTIVATED)
        ->and($passwordless->tokens()->count())->toBe(0)
        ->and(DeviceToken::query()->where('user_id', $passwordless->id)->count())->toBe(0);
});

it('rejects a wrong code with ACCOUNT_001', function (): void {
    Notification::fake();
    $code = $this->requestReauthCode($this->user);

    postJson('/api/v1/account/deactivate', ['reauth_code' => $this->wrongReauthCode($code)])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'ACCOUNT_001');

    expect($this->user->fresh()->status)->toBe(UserStatus::ACTIVE);
});

it('refuses the password and a code together without spending the code', function (): void {
    Notification::fake();
    $code = $this->requestReauthCode($this->user);

    postJson('/api/v1/account/deactivate', ['password' => 'Str0ng!Pass1', 'reauth_code' => $code])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'VALIDATION_FAILED')
        ->assertJsonPath('error.details.password.0', __('users.step_up.only_one'));

    expect($this->user->fresh()->status)->toBe(UserStatus::ACTIVE);

    postJson('/api/v1/account/deactivate', ['reauth_code' => $code])->assertNoContent();
});

it('refuses a deactivation confirmed with neither the password nor a code', function (): void {
    postJson('/api/v1/account/deactivate', ['reason' => 'Leaving'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['password', 'reauth_code'], 'error.details');

    expect($this->user->fresh()->status)->toBe(UserStatus::ACTIVE);
});

it('tells an account without a password to confirm with the code', function (): void {
    $passwordless = User::factory()->create(['password' => null]);
    Sanctum::actingAs($passwordless, ['*']);

    postJson('/api/v1/account/deactivate', ['password' => 'Guess!Pass1'])
        ->assertStatus(422)
        ->assertJsonPath('error.details.password.0', __('users.step_up.no_password'));

    postJson('/api/v1/account/deactivate', [])
        ->assertStatus(422)
        ->assertJsonPath('error.details.reauth_code.0', __('users.step_up.code_required'));

    expect($passwordless->fresh()->status)->toBe(UserStatus::ACTIVE);
});

it('caps code attempts per hour like the deletion', function (): void {
    config()->set('qbazaar.account.contact_change_attempts_per_hour', 2);

    postJson('/api/v1/account/deactivate', ['reauth_code' => '000000'])->assertStatus(422);
    postJson('/api/v1/account/deactivate', ['reauth_code' => '000000'])->assertStatus(422);
    postJson('/api/v1/account/deactivate', ['reauth_code' => '000000'])->assertStatus(429);

    expect($this->user->fresh()->status)->toBe(UserStatus::ACTIVE);
});
