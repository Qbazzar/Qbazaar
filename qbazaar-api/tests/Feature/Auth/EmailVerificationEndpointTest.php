<?php

declare(strict_types=1);

use App\Enums\OtpPurpose;
use App\Models\User;
use App\Services\Auth\OtpService;
use App\Services\Auth\RefreshTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Cache::flush();

    $this->user = User::factory()->create([
        'email' => 'verify@example.qa',
        'email_verified' => false,
    ]);
});

/**
 * Helper: mint a signed verify-email URL the same way the
 * EmailVerificationNotification does.
 */
function signedVerifyEmailUrl(User $user, ?int $minutes = null): string
{
    return URL::temporarySignedRoute(
        'api.v1.auth.verify-email',
        Carbon::now()->addMinutes($minutes ?? (int) config('auth.verification.expire', 60)),
        [
            'id' => $user->getKey(),
            'hash' => sha1($user->email),
        ],
    );
}

it('verifies the email on a valid signed URL and returns 200', function (): void {
    Sanctum::actingAs($this->user, ['*']);
    $url = signedVerifyEmailUrl($this->user);

    getJson($url)
        ->assertOk()
        ->assertJson(
            fn ($json) => $json
                ->where('success', true)
                ->where('data.email_verified', true)
                ->where('data.message_key', 'messages.auth.email_verified')
                ->etc(),
        );

    expect($this->user->fresh()->email_verified)->toBeTrue();
});

it('is idempotent: a second hit on the same signed URL still returns 200', function (): void {
    Sanctum::actingAs($this->user, ['*']);
    $url = signedVerifyEmailUrl($this->user);

    getJson($url)->assertOk();

    // The user is now verified — the same URL should still 200, with the
    // "already verified" message_key.
    getJson($url)
        ->assertOk()
        ->assertJson(
            fn ($json) => $json
                ->where('data.email_verified', true)
                ->where('data.message_key', 'messages.auth.email_already_verified')
                ->etc(),
        );
});

it('rejects an unsigned URL with a 403 via the signed middleware', function (): void {
    $unsigned = route('api.v1.auth.verify-email', [
        'id' => $this->user->getKey(),
        'hash' => sha1($this->user->email),
    ]);

    getJson($unsigned)->assertStatus(403);

    expect($this->user->fresh()->email_verified)->toBeFalse();
});

it('rejects a URL whose signature was tampered with', function (): void {
    $url = signedVerifyEmailUrl($this->user);

    // Flip the last character of the signature query parameter.
    $tampered = preg_replace_callback('/(signature=)([^&]+)/', function (array $m): string {
        $sig = $m[2];
        $last = substr($sig, -1);
        $replacement = $last === 'a' ? 'b' : 'a';

        return $m[1] . substr($sig, 0, -1) . $replacement;
    }, $url);

    getJson((string) $tampered)->assertStatus(403);

    expect($this->user->fresh()->email_verified)->toBeFalse();
});

it('rejects an expired signed URL', function (): void {
    // Mint with 1-minute expiry, then jump 5 minutes forward in time.
    $url = signedVerifyEmailUrl($this->user, minutes: 1);

    Carbon::setTestNow(Carbon::now()->addMinutes(5));

    getJson($url)->assertStatus(403);

    Carbon::setTestNow(); // reset

    expect($this->user->fresh()->email_verified)->toBeFalse();
});

it('rejects when the hash does not match the user', function (): void {
    $url = URL::temporarySignedRoute(
        'api.v1.auth.verify-email',
        Carbon::now()->addMinutes(60),
        [
            'id' => $this->user->getKey(),
            'hash' => sha1('not-' . $this->user->email),
        ],
    );

    getJson($url)
        ->assertStatus(401)
        ->assertJson(
            fn ($json) => $json
                ->where('error.code', 'AUTH_010')
                ->etc(),
        );

    expect($this->user->fresh()->email_verified)->toBeFalse();
});

it('needs a session of the same account to mark the address verified', function (): void {
    $url = signedVerifyEmailUrl($this->user);

    getJson($url)
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'AUTH_010');

    Sanctum::actingAs(User::factory()->create(), ['*']);

    getJson($url)
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'FORBIDDEN');

    expect($this->user->fresh()->email_verified)->toBeFalse();
});

it('sends a browser to the web landing page, which repeats the call signed in', function (): void {
    $url = signedVerifyEmailUrl($this->user);
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
    $web = rtrim((string) config('qbazaar.web_url'), '/');

    get($url, ['Accept' => 'text/html'])->assertRedirect($web . '/verify-email?' . http_build_query([
        'id' => $this->user->getKey(),
        'hash' => sha1($this->user->email),
        'expires' => $query['expires'],
        'signature' => $query['signature'],
    ]));

    expect($this->user->fresh()->email_verified)->toBeFalse();
});

it('keeps an unverified address for its owner when the link is opened without the account', function (): void {
    Notification::fake();
    $registrantSession = app(RefreshTokenService::class)->issue($this->user);

    getJson(signedVerifyEmailUrl($this->user))->assertStatus(401);

    $code = app(OtpService::class)->issue('verify@example.qa', OtpPurpose::EMAIL_SIGN_IN)->rawCode;
    postJson('/api/v1/auth/email-otp/verify', ['email' => 'verify@example.qa', 'code' => $code])->assertOk();

    $fresh = $this->user->fresh();
    expect($fresh->email_verified)->toBeTrue()
        ->and($fresh->password)->toBeNull()
        ->and(PersonalAccessToken::findToken($registrantSession->accessToken))->toBeNull();

    postJson('/api/v1/auth/refresh', ['refresh_token' => $registrantSession->refreshToken])->assertStatus(401);
});
