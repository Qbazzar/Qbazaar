<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\Auth\OtpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Cache::flush();
    // RegisterUserAction now dispatches WelcomeNotification — fake it so
    // tests don't hit a real mailer.
    Notification::fake();
});

it('registers a new user and returns the auth envelope', function (): void {
    $payload = [
        'full_name' => 'Ahmed Al-Ali',
        'email' => 'ahmed@example.qa',
        'phone' => '+97455123456',
        'password' => 'Str0ng!Pass',
        'account_type' => 'private',
        'language' => 'ar',
        'accepted_terms' => true,
    ];

    $response = postJson('/api/v1/auth/register', $payload);

    $response
        ->assertCreated()
        ->assertJson(
            fn ($json) => $json
                ->where('success', true)
                ->where('data.user.full_name', 'Ahmed Al-Ali')
                ->where('data.user.email', 'ahmed@example.qa')
                ->where('data.user.phone', '+97455123456')
                ->where('data.user.account_type', 'private')
                ->where('data.user.status', 'active')
                ->where('data.user.email_verified', false)
                ->where('data.user.phone_verified', false)
                ->where('data.user.language', 'ar')
                ->has('data.user.id')
                ->has('data.user.created_at')
                ->has('data.tokens.access_token')
                ->has('data.tokens.refresh_token')
                ->where('data.tokens.token_type', 'Bearer')
                ->has('data.tokens.expires_in')
                ->etc(),
        );

    expect(User::query()->where('email', 'ahmed@example.qa')->exists())->toBeTrue();
});

it('rejects invalid phone formats', function (): void {
    $response = postJson('/api/v1/auth/register', [
        'full_name' => 'Bad Phone',
        'email' => 'bad@example.qa',
        'phone' => '0501234567', // missing +974
        'password' => 'Str0ng!Pass',
        'account_type' => 'private',
        'accepted_terms' => true,
    ]);

    $response
        ->assertStatus(422)
        ->assertJson(
            fn ($json) => $json
                ->where('success', false)
                ->where('error.code', 'VALIDATION_FAILED')
                ->has('error.details.phone')
                ->etc(),
        );
});

it('rejects duplicate email with AUTH-style validation', function (): void {
    User::factory()->create(['email' => 'taken@example.qa']);

    $response = postJson('/api/v1/auth/register', [
        'full_name' => 'Dup Email',
        'email' => 'taken@example.qa',
        'phone' => '+97455999888',
        'password' => 'Str0ng!Pass',
        'account_type' => 'private',
        'accepted_terms' => true,
    ]);

    $response
        ->assertStatus(422)
        ->assertJson(
            fn ($json) => $json
                ->where('success', false)
                ->where('error.code', 'VALIDATION_FAILED')
                ->has('error.details.email')
                ->etc(),
        );
});

it('rejects weak passwords missing symbol or digit', function (): void {
    $response = postJson('/api/v1/auth/register', [
        'full_name' => 'Weak Pass',
        'email' => 'weak@example.qa',
        'phone' => '+97455111222',
        'password' => 'weakpass', // no upper, no digit, no symbol
        'account_type' => 'private',
        'accepted_terms' => true,
    ]);

    $response
        ->assertStatus(422)
        ->assertJson(
            fn ($json) => $json
                ->where('error.code', 'VALIDATION_FAILED')
                ->has('error.details.password')
                ->etc(),
        );
});

it('requires accepted_terms to be true', function (): void {
    $response = postJson('/api/v1/auth/register', [
        'full_name' => 'No Terms',
        'email' => 'noterms@example.qa',
        'phone' => '+97455333444',
        'password' => 'Str0ng!Pass',
        'account_type' => 'private',
        'accepted_terms' => false,
    ]);

    $response
        ->assertStatus(422)
        ->assertJson(
            fn ($json) => $json
                ->where('error.code', 'VALIDATION_FAILED')
                ->has('error.details.accepted_terms')
                ->etc(),
        );
});

function registerPayload(string $email, string $phone): array
{
    return [
        'full_name' => 'Real Owner',
        'email' => $email,
        'phone' => $phone,
        'password' => 'Str0ng!Pass',
        'account_type' => 'private',
        'accepted_terms' => true,
    ];
}

it('gives the number to the new registrant when the earlier holder never verified it', function (): void {
    $squatter = User::factory()->create(['phone' => '+97455444555', 'phone_verified' => false]);

    postJson('/api/v1/auth/register', registerPayload('owner@example.qa', '+97455444555'))->assertCreated();

    expect($squatter->fresh()->phone)->toBeNull()
        ->and($squatter->fresh()->phone_verified)->toBeFalse()
        ->and(User::query()->where('phone', '+97455444555')->value('email'))->toBe('owner@example.qa');
});

it('refuses a number another account has verified', function (): void {
    User::factory()->phoneVerified()->create(['phone' => '+97455444555']);

    postJson('/api/v1/auth/register', registerPayload('late@example.qa', '+97455444555'))
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'VALIDATION_FAILED')
        ->assertJsonValidationErrors(['phone'], 'error.details');
});

it('verifies only the account that holds the number once the squatter has lost it', function (): void {
    $squatter = User::factory()->create(['phone' => '+97455444555', 'phone_verified' => false]);
    postJson('/api/v1/auth/register', registerPayload('owner@example.qa', '+97455444555'))->assertCreated();

    $code = app(OtpService::class)->issue('+97455444555')->rawCode;
    postJson('/api/v1/auth/verify-otp', ['phone' => '+97455444555', 'code' => $code])->assertOk();

    expect(User::query()->where('email', 'owner@example.qa')->value('phone_verified'))->toBeTruthy()
        ->and($squatter->fresh()->phone_verified)->toBeFalse();
});
