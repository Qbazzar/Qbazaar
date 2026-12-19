<?php

declare(strict_types=1);

use App\Enums\SocialProvider;
use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Services\Auth\Social\FacebookGraphVerifier;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

const FB_TEST_APP_ID = '1112223334';

function fbFails(ErrorCode $code): Closure
{
    return fn (DomainException $exception): bool => $exception->errorCode === $code;
}

/**
 * @param array<string, mixed> $debug
 * @param array<string, mixed> $me
 */
function fakeFacebook(array $debug = [], array $me = [], int $debugStatus = 200): void
{
    Http::fake([
        'graph.facebook.com/*/debug_token*' => Http::response(['data' => [...['is_valid' => true, 'type' => 'USER', 'user_id' => 'fb-sub-1', 'app_id' => FB_TEST_APP_ID, 'expires_at' => 0], ...$debug]], $debugStatus),
        'graph.facebook.com/*/me*' => Http::response([...['id' => 'fb-sub-1', 'name' => 'Sara Fake', 'email' => 'Sara@Example.qa'], ...$me]),
    ]);
}

function verifyFacebook(string $token = 'fake-user-token'): mixed
{
    return app(FacebookGraphVerifier::class)->verify(SocialProvider::FACEBOOK, $token);
}

beforeEach(function (): void {
    config(['services.facebook.app_id' => FB_TEST_APP_ID, 'services.facebook.app_secret' => 'fake-app-secret']);
});

it('returns the identity of a valid token issued to our app', function (): void {
    fakeFacebook();

    $identity = verifyFacebook();

    expect($identity->provider)->toBe(SocialProvider::FACEBOOK)
        ->and($identity->subject)->toBe('fb-sub-1')
        ->and($identity->email)->toBe('sara@example.qa')
        ->and($identity->name)->toBe('Sara Fake');

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/debug_token')
        && $request['access_token'] === FB_TEST_APP_ID . '|fake-app-secret'
        && $request['input_token'] === 'fake-user-token');
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/me')
        && $request['appsecret_proof'] === hash_hmac('sha256', 'fake-user-token', 'fake-app-secret'));
});

it('rejects a token issued to another app', function (): void {
    fakeFacebook(['app_id' => '9998887776']);

    expect(fn () => verifyFacebook())->toThrow(fbFails(ErrorCode::AUTH_SOCIAL_TOKEN_INVALID));
});

it('rejects an invalid or expired token', function (): void {
    fakeFacebook(['is_valid' => false]);
    expect(fn () => verifyFacebook())->toThrow(fbFails(ErrorCode::AUTH_SOCIAL_TOKEN_INVALID));

    fakeFacebook(['expires_at' => time() - 60]);
    expect(fn () => verifyFacebook())->toThrow(fbFails(ErrorCode::AUTH_SOCIAL_TOKEN_INVALID));
});

it('rejects a token Facebook refuses outright', function (): void {
    fakeFacebook([], [], 400);

    expect(fn () => verifyFacebook())->toThrow(fbFails(ErrorCode::AUTH_SOCIAL_TOKEN_INVALID));
});

it('refuses an account that shares no email', function (): void {
    fakeFacebook([], ['email' => null]);

    expect(fn () => verifyFacebook())->toThrow(fbFails(ErrorCode::AUTH_SOCIAL_EMAIL_MISSING));
});

it('is unavailable without the app id and secret, without calling Facebook', function (): void {
    Http::fake();
    config(['services.facebook.app_secret' => null]);

    expect(fn () => verifyFacebook())->toThrow(fbFails(ErrorCode::AUTH_SOCIAL_PROVIDER_UNAVAILABLE));

    Http::assertNothingSent();
});

it('is unavailable when Facebook answers with a server error', function (): void {
    fakeFacebook([], [], 503);

    expect(fn () => verifyFacebook())->toThrow(fbFails(ErrorCode::AUTH_SOCIAL_PROVIDER_UNAVAILABLE));
});

it('rejects an app or page token that is not a user token', function (): void {
    fakeFacebook(['type' => 'APP']);
    expect(fn () => verifyFacebook())->toThrow(fbFails(ErrorCode::AUTH_SOCIAL_TOKEN_INVALID));

    fakeFacebook(['type' => 'PAGE']);
    expect(fn () => verifyFacebook())->toThrow(fbFails(ErrorCode::AUTH_SOCIAL_TOKEN_INVALID));
});

it('rejects a token whose owner differs from the account /me returns', function (): void {
    fakeFacebook(['user_id' => 'someone-else']);
    expect(fn () => verifyFacebook())->toThrow(fbFails(ErrorCode::AUTH_SOCIAL_TOKEN_INVALID));

    fakeFacebook(['user_id' => null]);
    expect(fn () => verifyFacebook())->toThrow(fbFails(ErrorCode::AUTH_SOCIAL_TOKEN_INVALID));
});

it('logs only the exception class when Graph is unreachable, never the URL or secret', function (): void {
    /** @var list<MessageLogged> $warnings */
    $warnings = [];
    Event::listen(MessageLogged::class, function (MessageLogged $logged) use (&$warnings): void {
        if ($logged->level === 'warning') {
            $warnings[] = $logged;
        }
    });
    Http::fake(fn () => throw new ConnectionException('cURL error 28 for https://example.invalid/debug_token?access_token=' . FB_TEST_APP_ID . '|fake-app-secret'));

    expect(fn () => verifyFacebook())->toThrow(fbFails(ErrorCode::AUTH_SOCIAL_PROVIDER_UNAVAILABLE));

    $classOnly = array_filter($warnings, fn (MessageLogged $logged): bool => $logged->context === ['exception' => ConnectionException::class]);
    $leaked = array_filter($warnings, fn (MessageLogged $logged): bool => str_contains($logged->message . json_encode($logged->context, JSON_THROW_ON_ERROR), 'fake-app-secret'));

    expect($classOnly)->toHaveCount(1)->and($leaked)->toBeEmpty();
});
