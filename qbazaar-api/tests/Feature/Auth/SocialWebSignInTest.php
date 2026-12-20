<?php

declare(strict_types=1);

use App\Enums\SocialProvider;
use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Auth\Social\SocialIdentity;
use App\Services\Auth\Social\SocialSignUpTicket;
use App\Services\Auth\Social\SocialTokenVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

final class WebFakeVerifier implements SocialTokenVerifier
{
    /** @var array<string, SocialIdentity> */
    public array $identities = [];

    public function verify(SocialProvider $provider, string $idToken): SocialIdentity
    {
        return $this->identities[$provider->value . ':' . $idToken]
            ?? throw new DomainException(ErrorCode::AUTH_SOCIAL_TOKEN_INVALID);
    }
}

/**
 * @return array<string, mixed>
 */
function webSignUpDetails(string $phone = '+97455777888'): array
{
    return ['full_name' => 'Sara Al-Kuwari', 'phone' => $phone, 'account_type' => 'private', 'accepted_terms' => true];
}

beforeEach(function (): void {
    Cache::flush();
    Notification::fake();
    config([
        'services.google.web_client_id' => 'web-client.fake',
        'services.google.client_secret' => 'fake-google-secret',
    ]);

    $this->verifier = new WebFakeVerifier;
    $this->verifier->identities['google:good-token'] = new SocialIdentity(SocialProvider::GOOGLE, 'google-sub-1', 'owner@example.qa', 'Ahmed Al-Ali');
    $this->verifier->identities['apple:apple-token'] = new SocialIdentity(SocialProvider::APPLE, 'apple-sub-1', 'relay@privaterelay.appleid.com', null, nonce: hash('sha256', 'raw-nonce'));
    app()->instance(SocialTokenVerifier::class, $this->verifier);
});

it('exchanges a Google code server-side and hands a ticket to a new person', function (): void {
    Http::fake(['oauth2.googleapis.com/*' => Http::response(['id_token' => 'good-token'])]);

    $ticket = postJson('/api/v1/auth/social/google', ['code' => 'one-time-code'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'AUTH_011')
        ->assertJsonPath('error.details.email', 'owner@example.qa')
        ->json('error.details.ticket');

    expect($ticket)->toBeString();
    Http::assertSent(fn (Request $request): bool => $request['redirect_uri'] === 'postmessage'
        && $request['client_id'] === 'web-client.fake'
        && $request['client_secret'] === 'fake-google-secret'
        && $request['code'] === 'one-time-code');

    postJson('/api/v1/auth/social/google', ['ticket' => $ticket, ...webSignUpDetails()])
        ->assertCreated()
        ->assertJsonPath('data.user.email', 'owner@example.qa')
        ->assertJsonPath('data.user.phone_verified', false);

    Http::assertSentCount(1);
    expect(SocialAccount::query()->sole()->provider_user_id)->toBe('google-sub-1');
});

it('spends a ticket only once', function (): void {
    $ticket = app(SocialSignUpTicket::class)->issue($this->verifier->identities['google:good-token']);

    postJson('/api/v1/auth/social/google', ['ticket' => $ticket, ...webSignUpDetails()])->assertCreated();

    postJson('/api/v1/auth/social/google', ['ticket' => $ticket, ...webSignUpDetails('+97455111222')])
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'AUTH_013');
    expect(User::query()->count())->toBe(1);
});

it('keeps the ticket usable when the first phone number was taken', function (): void {
    User::factory()->phoneVerified()->create(['phone' => '+97455777888']);
    $ticket = app(SocialSignUpTicket::class)->issue($this->verifier->identities['google:good-token']);

    postJson('/api/v1/auth/social/google', ['ticket' => $ticket, ...webSignUpDetails()])->assertStatus(422);

    postJson('/api/v1/auth/social/google', ['ticket' => $ticket, ...webSignUpDetails('+97455333444')])->assertCreated();
});

it('refuses forged, foreign and expired tickets', function (): void {
    $service = app(SocialSignUpTicket::class);
    $ticket = $service->issue($this->verifier->identities['google:good-token']);

    postJson('/api/v1/auth/social/google', ['ticket' => 'forged', ...webSignUpDetails()])->assertStatus(401);
    postJson('/api/v1/auth/social/apple', ['ticket' => $ticket, ...webSignUpDetails()])->assertStatus(401);

    $expired = Crypt::encryptString((string) json_encode(['p' => 'google', 's' => 'x', 'e' => 'a@example.qa', 'n' => null, 'j' => 'abc', 'x' => time() - 1]));
    Cache::put('auth:social-ticket:abc', true, 600);
    postJson('/api/v1/auth/social/google', ['ticket' => $expired, ...webSignUpDetails()])->assertStatus(401);

    expect(User::query()->count())->toBe(0);
});

it('requires the sign-up details together with a ticket', function (): void {
    $ticket = app(SocialSignUpTicket::class)->issue($this->verifier->identities['google:good-token']);

    postJson('/api/v1/auth/social/google', ['ticket' => $ticket])->assertStatus(422);
});

it('maps a Google refusal to 401', function (): void {
    Http::fake(['oauth2.googleapis.com/*' => Http::response(['error' => 'invalid_grant'], 400)]);

    postJson('/api/v1/auth/social/google', ['code' => 'stale'])->assertStatus(401)->assertJsonPath('error.code', 'AUTH_013');
});

it('maps a Google outage to 503', function (): void {
    // A second Http::fake would not replace the first stub for the same URL, hence its own test.
    Http::fake(['oauth2.googleapis.com/*' => Http::response('', 500)]);
    postJson('/api/v1/auth/social/google', ['code' => 'x'])->assertStatus(503)->assertJsonPath('error.code', 'AUTH_015');
});

it('logs only the exception class when Google is unreachable', function (): void {
    Log::spy();
    Http::fake(fn () => throw new ConnectionException('cURL error 28 for https://example.invalid/token?client_secret=fake-google-secret'));
    postJson('/api/v1/auth/social/google', ['code' => 'x'])->assertStatus(503)->assertJsonPath('error.code', 'AUTH_015');

    $onlyTheClass = fn (string $message, array $context): bool => $context === ['exception' => ConnectionException::class] && str_contains($message, 'fake-google-secret') === false;

    Log::shouldHaveReceived('warning')->once()->withArgs($onlyTheClass);
});

it('is unavailable for the Google code flow without the web client keys', function (): void {
    Http::fake();
    config(['services.google.client_secret' => null]);

    postJson('/api/v1/auth/social/google', ['code' => 'x'])->assertStatus(503)->assertJsonPath('error.code', 'AUTH_015');

    Http::assertNothingSent();
});

it('accepts an Apple token whose nonce matches, raw or hashed', function (): void {
    postJson('/api/v1/auth/social/apple', ['id_token' => 'apple-token', 'nonce' => 'raw-nonce'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'AUTH_011');

    $this->verifier->identities['apple:raw'] = new SocialIdentity(SocialProvider::APPLE, 'apple-sub-2', 'raw@privaterelay.appleid.com', null, nonce: 'raw-nonce');
    postJson('/api/v1/auth/social/apple', ['id_token' => 'raw', 'nonce' => 'raw-nonce'])->assertStatus(422)->assertJsonPath('error.code', 'AUTH_011');
});

it('rejects an Apple token whose nonce differs or is missing', function (): void {
    postJson('/api/v1/auth/social/apple', ['id_token' => 'apple-token', 'nonce' => 'other-nonce'])
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'AUTH_013');

    $this->verifier->identities['apple:no-nonce'] = new SocialIdentity(SocialProvider::APPLE, 'apple-sub-3', 'x@privaterelay.appleid.com', null);
    postJson('/api/v1/auth/social/apple', ['id_token' => 'no-nonce', 'nonce' => 'raw-nonce'])->assertStatus(401);
});

it('requires the nonce on the web Apple flow', function (): void {
    postJson('/api/v1/auth/social/apple', ['id_token' => 'apple-token', 'client' => 'web'])
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'AUTH_013');

    postJson('/api/v1/auth/social/apple', ['id_token' => 'apple-token', 'client' => 'web', 'nonce' => 'raw-nonce'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'AUTH_011');
});

it('rejects an unknown client value', function (): void {
    postJson('/api/v1/auth/social/apple', ['id_token' => 'apple-token', 'client' => 'tv'])->assertStatus(422);
});

it('keeps the mobile id_token call working without a nonce', function (): void {
    postJson('/api/v1/auth/social/apple', ['id_token' => 'apple-token'])->assertStatus(422)->assertJsonPath('error.code', 'AUTH_011');
});

it('uses the first-time Apple name when the token has none', function (): void {
    postJson('/api/v1/auth/social/apple', ['id_token' => 'apple-token', 'name' => 'Sara Fake'])
        ->assertStatus(422)
        ->assertJsonPath('error.details.full_name', 'Sara Fake');
});

it('only accepts the credential that fits the provider', function (): void {
    postJson('/api/v1/auth/social/apple', ['code' => 'x'])->assertStatus(422);
    postJson('/api/v1/auth/social/facebook', ['id_token' => 'x'])->assertStatus(422);
    postJson('/api/v1/auth/social/google', ['access_token' => 'x'])->assertStatus(422);
});

describe('Facebook through the real Graph verifier', function (): void {
    beforeEach(function (): void {
        app()->forgetInstance(SocialTokenVerifier::class);
        config(['services.facebook.app_id' => '1112223334', 'services.facebook.app_secret' => 'fake-app-secret']);
    });

    it('signs up a new person with their confirmed email', function (): void {
        Http::fake([
            'graph.facebook.com/*/debug_token*' => Http::response(['data' => ['is_valid' => true, 'type' => 'USER', 'user_id' => 'fb-1', 'app_id' => '1112223334']]),
            'graph.facebook.com/*/me*' => Http::response(['id' => 'fb-1', 'name' => 'Sara Fake', 'email' => 'sara@example.qa']),
        ]);

        $ticket = postJson('/api/v1/auth/social/facebook', ['access_token' => 'fake-user-token'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'AUTH_011')
            ->json('error.details.ticket');

        postJson('/api/v1/auth/social/facebook', ['ticket' => $ticket, ...webSignUpDetails()])
            ->assertCreated()
            ->assertJsonPath('data.user.email', 'sara@example.qa');
    });

    it('answers a localized 422 when Facebook shares no email', function (): void {
        Http::fake([
            'graph.facebook.com/*/debug_token*' => Http::response(['data' => ['is_valid' => true, 'type' => 'USER', 'user_id' => 'fb-1', 'app_id' => '1112223334']]),
            'graph.facebook.com/*/me*' => Http::response(['id' => 'fb-1', 'name' => 'No Mail']),
        ]);

        postJson('/api/v1/auth/social/facebook', ['access_token' => 'fake-user-token'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'AUTH_016')
            ->assertJsonPath('error.message', __('errors.auth.social.email.missing'));

        expect(User::query()->count())->toBe(0);
    });

    it('is unavailable until the app keys are saved', function (): void {
        config(['services.facebook.app_id' => null]);
        Http::fake();

        postJson('/api/v1/auth/social/facebook', ['access_token' => 'x'])->assertStatus(503)->assertJsonPath('error.code', 'AUTH_015');
    });
});
