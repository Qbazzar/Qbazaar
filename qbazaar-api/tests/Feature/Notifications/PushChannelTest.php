<?php

declare(strict_types=1);

use App\Enums\AdStatus;
use App\Jobs\Notifications\RetryPushDeliveryJob;
use App\Models\DeviceToken;
use App\Models\RefreshToken;
use App\Models\User;
use App\Notifications\Ads\AdApprovedNotification;
use App\Notifications\Channels\PushChannel;
use App\Services\Push\Apns\ApnsPushSender;
use App\Services\Push\FcmPushSender;
use App\Services\Push\PushDispatcher;
use App\Services\Push\PushMessage;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Exception\Messaging\InvalidMessage;
use Kreait\Firebase\Exception\Messaging\NotFound;
use Kreait\Firebase\Exception\Messaging\ServerUnavailable;
use Kreait\Firebase\Exception\MessagingException;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\MessageTarget;
use Kreait\Firebase\Messaging\MulticastSendReport;
use Kreait\Firebase\Messaging\SendReport;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\postJson;

use Tests\Concerns\CreatesAds;

uses(RefreshDatabase::class, CreatesAds::class);

/**
 * Push delivery end to end, with the providers faked at their edge: the
 * kreait Messaging client for FCM, Http::fake() for APNs.
 */
beforeEach(function (): void {
    $this->seedReferenceData();
    $this->seller = User::factory()->create();
    $this->ad = $this->makeAd($this->seller, ['status' => AdStatus::ACTIVE->value]);
    $this->notification = new AdApprovedNotification($this->ad);

    config()->set('firebase.projects.app.credentials', null);
    config()->set('services.apns', ['key_id' => null, 'team_id' => null, 'private_key' => null, 'topic' => 'com.qbazaar.app', 'environment' => 'production']);
});

function configurePushFcm(): void
{
    config()->set('firebase.projects.app.credentials', '{"type":"service_account"}');
}

/** @return array{private: string, public: string} a throwaway P-256 key, like an APNs .p8 */
function apnsTestKeyPair(): array
{
    $options = ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'];
    // Windows PHP builds need their own openssl.cnf to generate keys.
    $cnf = dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf';
    $config = is_file($cnf) ? ['config' => $cnf] : [];

    $key = openssl_pkey_new([...$options, ...$config]);
    if ($key === false) {
        test()->markTestSkipped('OpenSSL cannot generate an EC key here.');
    }

    openssl_pkey_export($key, $private, null, $config);
    $details = openssl_pkey_get_details($key);

    return ['private' => (string) $private, 'public' => (string) ($details['key'] ?? '')];
}

/** @return string the public key, to verify the provider token with */
function configurePushApns(): string
{
    $pair = apnsTestKeyPair();

    config()->set('services.apns', [
        'key_id' => 'KEY1234567',
        'team_id' => 'TEAM123456',
        'private_key' => $pair['private'],
        'topic' => 'com.qbazaar.app',
        'environment' => 'production',
    ]);

    return $pair['public'];
}

/**
 * Binds a fake kreait client and records every multicast it is asked for.
 *
 * @param array<string, MessagingException> $failures by device token
 * @return ArrayObject<int, array{message: CloudMessage, tokens: list<string>}>
 */
function fakeFcm(array $failures = []): ArrayObject
{
    $calls = new ArrayObject;
    $messaging = Mockery::mock(Messaging::class);
    $messaging->shouldReceive('sendMulticast')->andReturnUsing(function (CloudMessage $message, array $tokens) use ($calls, $failures): MulticastSendReport {
        $calls[] = ['message' => $message, 'tokens' => $tokens];

        return MulticastSendReport::withItems(array_map(function (string $token) use ($failures): SendReport {
            $target = MessageTarget::with(MessageTarget::TOKEN, $token);

            return isset($failures[$token])
                ? SendReport::failure($target, $failures[$token])
                : SendReport::success($target, ['name' => 'projects/qbazaar/messages/1']);
        }, $tokens));
    });
    app()->instance(Messaging::class, $messaging);

    return $calls;
}

function iosToken(): string
{
    return bin2hex(random_bytes(32));
}

function chatPush(): PushMessage
{
    return PushMessage::fromPayload([
        'category' => 'message.new',
        'title' => 'رسالة جديدة من سارة',
        'body' => 'هل ما زال متوفراً؟',
        'cta_url' => 'https://qbazaar.qa/account/messages?c=01jconversation0000000000a',
        'conversation_id' => '01jconversation0000000000a',
        'message_id' => '01jmessage000000000000000a',
        'icon' => 'chat',
    ]);
}

// ─── Channel selection ────────────────────────────────────────────────

it('omits push when no provider is configured, even with device tokens', function (): void {
    DeviceToken::factory()->create(['user_id' => $this->seller->id]);

    expect($this->notification->via($this->seller))->toBe(['mail', 'database']);
});

it('omits push when the FCM credentials point at a missing file', function (): void {
    config()->set('firebase.projects.app.credentials', 'storage/app/definitely-not-there.json');
    DeviceToken::factory()->create(['user_id' => $this->seller->id]);

    expect($this->notification->via($this->seller))->not->toContain(PushChannel::class);
});

it('adds push when FCM is configured and the user has a device it reaches', function (): void {
    configurePushFcm();
    DeviceToken::factory()->create(['user_id' => $this->seller->id]);

    expect($this->notification->via($this->seller))->toBe(['mail', 'database', PushChannel::class]);
});

it('omits push for a user without device tokens', function (): void {
    configurePushFcm();

    expect($this->notification->via($this->seller))->not->toContain(PushChannel::class);
});

it('reaches an iOS-only user only once APNs is configured', function (): void {
    configurePushFcm();
    DeviceToken::factory()->create(['user_id' => $this->seller->id, 'platform' => 'ios', 'token' => iosToken()]);

    expect($this->notification->via($this->seller))->not->toContain(PushChannel::class);

    configurePushApns();

    expect($this->notification->via($this->seller))->toContain(PushChannel::class);
});

// ─── Message shape ────────────────────────────────────────────────────

it('keeps the web push data-only with the four keys the service worker reads', function (): void {
    $payload = $this->notification->toArray($this->seller);
    $message = app(FcmPushSender::class)->webMessage($this->notification->toPush($this->seller))->jsonSerialize();

    // A top-level notification block would make the firebase web SDK show a duplicate.
    expect($message)->not->toHaveKey('notification')
        ->and($message)->not->toHaveKey('android')
        ->and($message['data'])->toBe([
            'title' => (string) $payload['title'],
            'body' => (string) $payload['body'],
            'category' => 'ad.approved',
            'cta_url' => (string) $payload['cta_url'],
        ]);
});

it('gives Android a notification block, the routing data and the default channel', function (): void {
    $message = app(FcmPushSender::class)->androidMessage(chatPush())->jsonSerialize();
    $android = $message['android'];

    expect($message['notification'])->toMatchArray(['title' => 'رسالة جديدة من سارة', 'body' => 'هل ما زال متوفراً؟'])
        ->and($message['data'])->toBe([
            'title' => 'رسالة جديدة من سارة',
            'body' => 'هل ما زال متوفراً؟',
            'category' => 'message.new',
            'cta_url' => 'https://qbazaar.qa/account/messages?c=01jconversation0000000000a',
            'conversation_id' => '01jconversation0000000000a',
            'message_id' => '01jmessage000000000000000a',
        ])
        ->and($android['priority'])->toBe('high')
        ->and($android['notification']['channel_id'])->toBe('default')
        ->and($android['notification'])->not->toHaveKey('tag');
});

it('lets a newer push of the same kind replace the older one', function (): void {
    $message = new PushMessage('QBazaar', '3 new ads match', 'search.digest', 'https://qbazaar.qa/account/saved-searches', collapseKey: 'search-digest');
    $android = app(FcmPushSender::class)->androidMessage($message)->jsonSerialize()['android'];

    expect($android['collapse_key'])->toBe('search-digest')
        ->and($android['notification']['tag'])->toBe('search-digest');
});

// ─── FCM delivery ─────────────────────────────────────────────────────

it('sends web and Android over FCM, each with its own shape, and prunes dead tokens once', function (): void {
    configurePushFcm();
    $web = DeviceToken::factory()->create(['user_id' => $this->seller->id, 'platform' => 'web']);
    $android = DeviceToken::factory()->create(['user_id' => $this->seller->id, 'platform' => 'android']);
    $unregistered = DeviceToken::factory()->create(['user_id' => $this->seller->id, 'platform' => 'android']);
    $invalid = DeviceToken::factory()->create(['user_id' => $this->seller->id, 'platform' => 'web']);
    $calls = fakeFcm([
        $unregistered->token => NotFound::becauseTokenNotFound($unregistered->token),
        $invalid->token => new InvalidMessage('The registration token is not a valid FCM registration token'),
    ]);

    app(PushChannel::class)->send($this->seller, $this->notification);

    $byPlatform = collect($calls->getArrayCopy())->keyBy(fn (array $call): string => array_key_exists('android', $call['message']->jsonSerialize()) ? 'android' : 'web');
    expect($calls)->toHaveCount(2)
        ->and($byPlatform['web']['tokens'])->toEqualCanonicalizing([$web->token, $invalid->token])
        ->and($byPlatform['android']['tokens'])->toEqualCanonicalizing([$android->token, $unregistered->token])
        ->and(DeviceToken::query()->pluck('id')->all())->toEqualCanonicalizing([$web->id, $android->id]);
});

it('retries only the devices a transient FCM error missed', function (): void {
    configurePushFcm();
    Queue::fake();
    $delivered = DeviceToken::factory()->create(['user_id' => $this->seller->id, 'platform' => 'android']);
    $missed = DeviceToken::factory()->create(['user_id' => $this->seller->id, 'platform' => 'android']);
    fakeFcm([$missed->token => new ServerUnavailable('Service unavailable')]);

    app(PushChannel::class)->send($this->seller, $this->notification);

    Queue::assertPushed(RetryPushDeliveryJob::class, fn (RetryPushDeliveryJob $job): bool => $job->deviceTokenIds === [$missed->id]
        && $job->attempt === 1
        && $job->delay === PushDispatcher::RETRY_DELAYS[0]);
    expect(DeviceToken::query()->count())->toBe(2);

    // The retry pushes the missed device alone.
    $calls = fakeFcm();
    Queue::fake();
    $job = new RetryPushDeliveryJob($this->seller->id, [$missed->id], chatPush(), 1);
    $job->handle(app(PushDispatcher::class));

    expect($calls)->toHaveCount(1)
        ->and($calls[0]['tokens'])->toBe([$missed->token]);
    Queue::assertNothingPushed();
    expect($delivered->exists)->toBeTrue();
});

it('gives up after the last retry', function (): void {
    configurePushFcm();
    Queue::fake();
    Log::spy();
    $missed = DeviceToken::factory()->create(['user_id' => $this->seller->id, 'platform' => 'android']);
    fakeFcm([$missed->token => new ServerUnavailable('Service unavailable')]);

    app(PushDispatcher::class)->retry($this->seller->id, [$missed->id], chatPush(), count(PushDispatcher::RETRY_DELAYS));

    Queue::assertNothingPushed();
    Log::shouldHaveReceived('warning')->with('push.gave_up', Mockery::any())->once();
});

it('sends nothing and breaks nothing when no provider is configured', function (): void {
    DeviceToken::factory()->create(['user_id' => $this->seller->id, 'platform' => 'android']);
    DeviceToken::factory()->create(['user_id' => $this->seller->id, 'platform' => 'ios', 'token' => iosToken()]);
    Http::fake();

    // Resolving the real kreait client here would throw: no credentials.
    $outcome = app(PushDispatcher::class)->sendToUser($this->seller->id, chatPush());

    expect($outcome->sent)->toBe(0);
    Http::assertNothingSent();
});

// ─── APNs delivery ────────────────────────────────────────────────────

it('pushes iOS devices straight to APNs with the alert, thread and routing data', function (): void {
    $publicKey = configurePushApns();
    $device = DeviceToken::factory()->create(['user_id' => $this->seller->id, 'platform' => 'ios', 'token' => iosToken()]);
    Http::fake(['api.push.apple.com/*' => Http::response('', 200)]);

    $outcome = app(PushDispatcher::class)->sendToUser($this->seller->id, chatPush());

    expect($outcome->delivered())->toBe(1);
    Http::assertSent(function (Request $request) use ($device, $publicKey): bool {
        $jwt = Str::after($request->header('Authorization')[0] ?? '', 'Bearer ');
        $claims = JWT::decode($jwt, new Key($publicKey, 'ES256'));
        $header = json_decode((string) base64_decode(strtr(explode('.', $jwt)[0], '-_', '+/')), true);
        $body = $request->data();

        return $request->url() === 'https://api.push.apple.com/3/device/' . $device->token
            && $request->hasHeader('apns-topic', 'com.qbazaar.app')
            && $request->hasHeader('apns-push-type', 'alert')
            && $request->hasHeader('apns-priority', '10')
            && $claims->iss === 'TEAM123456'
            && ($header['kid'] ?? null) === 'KEY1234567'
            && $body['aps'] === [
                'alert' => ['title' => 'رسالة جديدة من سارة', 'body' => 'هل ما زال متوفراً؟'],
                'sound' => 'default',
                'thread-id' => '01jconversation0000000000a',
            ]
            && $body['conversation_id'] === '01jconversation0000000000a'
            && $body['category'] === 'message.new'
            && $body['body']['conversation_id'] === '01jconversation0000000000a'
            && ! array_key_exists('badge', $body['aps']);
    });
});

it('talks to the APNs sandbox for development builds', function (): void {
    configurePushApns();
    config()->set('services.apns.environment', 'sandbox');
    DeviceToken::factory()->create(['user_id' => $this->seller->id, 'platform' => 'ios', 'token' => iosToken()]);
    Http::fake(['api.sandbox.push.apple.com/*' => Http::response('', 200)]);

    app(PushDispatcher::class)->sendToUser($this->seller->id, chatPush());

    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://api.sandbox.push.apple.com/3/device/'));
});

it('prunes iOS tokens APNs reports as unregistered or bad and keeps the rest', function (): void {
    configurePushApns();
    $unregistered = DeviceToken::factory()->create(['user_id' => $this->seller->id, 'platform' => 'ios', 'token' => iosToken()]);
    $bad = DeviceToken::factory()->create(['user_id' => $this->seller->id, 'platform' => 'ios', 'token' => iosToken()]);
    $healthy = DeviceToken::factory()->create(['user_id' => $this->seller->id, 'platform' => 'ios', 'token' => iosToken()]);
    Http::fake(fn (Request $request) => match (true) {
        str_ends_with($request->url(), $unregistered->token) => Http::response(['reason' => 'Unregistered', 'timestamp' => 1700000000000], 410),
        str_ends_with($request->url(), $bad->token) => Http::response(['reason' => 'BadDeviceToken'], 400),
        default => Http::response('', 200),
    });

    app(PushDispatcher::class)->sendToUser($this->seller->id, chatPush());

    expect(DeviceToken::query()->pluck('id')->all())->toBe([$healthy->id]);
});

it('retries iOS devices that APNs throttled or failed on', function (): void {
    configurePushApns();
    Queue::fake();
    $throttled = DeviceToken::factory()->create(['user_id' => $this->seller->id, 'platform' => 'ios', 'token' => iosToken()]);
    $failed = DeviceToken::factory()->create(['user_id' => $this->seller->id, 'platform' => 'ios', 'token' => iosToken()]);
    Http::fake(fn (Request $request) => str_ends_with($request->url(), $throttled->token)
        ? Http::response(['reason' => 'TooManyRequests'], 429)
        : Http::response(['reason' => 'ServiceUnavailable'], 503));

    app(PushDispatcher::class)->sendToUser($this->seller->id, chatPush());

    Queue::assertPushed(RetryPushDeliveryJob::class, fn (RetryPushDeliveryJob $job): bool => collect($job->deviceTokenIds)->sort()->values()->all() === collect([$throttled->id, $failed->id])->sort()->values()->all());
    expect(DeviceToken::query()->count())->toBe(2);
});

it('signs one APNs provider token and reuses it across pushes', function (): void {
    configurePushApns();
    DeviceToken::factory()->create(['user_id' => $this->seller->id, 'platform' => 'ios', 'token' => iosToken()]);
    Http::fake(['api.push.apple.com/*' => Http::response('', 200)]);

    app(PushDispatcher::class)->sendToUser($this->seller->id, chatPush());
    $this->travel(30)->minutes();
    app(PushDispatcher::class)->sendToUser($this->seller->id, chatPush());

    $bearers = Http::recorded()->map(fn (array $pair): string => $pair[0]->header('Authorization')[0] ?? '')->unique();
    expect(Http::recorded())->toHaveCount(2)
        ->and($bearers)->toHaveCount(1);
});

it('never logs a device token or the APNs key', function (): void {
    $logged = [];
    Log::listen(function ($event) use (&$logged): void {
        $logged[] = $event->message . json_encode($event->context);
    });
    configurePushApns();
    $device = DeviceToken::factory()->create(['user_id' => $this->seller->id, 'platform' => 'ios', 'token' => iosToken()]);
    Http::fake(['api.push.apple.com/*' => Http::response(['reason' => 'Unregistered'], 410)]);

    app(PushDispatcher::class)->sendToUser($this->seller->id, chatPush());

    expect($logged)->not->toBeEmpty()
        ->and(implode("\n", $logged))->not->toContain($device->token)
        ->and(implode("\n", $logged))->not->toContain('PRIVATE KEY');
});

it('skips iOS quietly when APNs is not configured and still sends Android', function (): void {
    configurePushFcm();
    Log::spy();
    $android = DeviceToken::factory()->create(['user_id' => $this->seller->id, 'platform' => 'android']);
    DeviceToken::factory()->create(['user_id' => $this->seller->id, 'platform' => 'ios', 'token' => iosToken()]);
    $calls = fakeFcm();
    Http::fake();

    app(PushDispatcher::class)->sendToUser($this->seller->id, chatPush());

    expect($calls)->toHaveCount(1)
        ->and($calls[0]['tokens'])->toBe([$android->token])
        ->and(DeviceToken::query()->count())->toBe(2);
    Http::assertNothingSent();
    Log::shouldHaveReceived('info')->with('push.provider_not_configured', Mockery::on(fn (array $context): bool => $context['provider'] === 'apns'))->once();
    Log::shouldNotHaveReceived('error');
});

// ─── Sessions ─────────────────────────────────────────────────────────

it('never pushes to a device whose session ended', function (): void {
    configurePushFcm();
    $ended = RefreshToken::query()->create([
        'id' => strtolower((string) Str::ulid()),
        'user_id' => $this->seller->id,
        'token_hash' => Hash::make('ended'),
        'expires_at' => now()->subDay(),
    ]);
    $live = RefreshToken::query()->create([
        'id' => strtolower((string) Str::ulid()),
        'user_id' => $this->seller->id,
        'token_hash' => Hash::make('live'),
        'expires_at' => now()->addDays(30),
    ]);
    DeviceToken::factory()->create(['user_id' => $this->seller->id, 'platform' => 'android', 'refresh_token_id' => $ended->id]);
    $current = DeviceToken::factory()->create(['user_id' => $this->seller->id, 'platform' => 'android', 'refresh_token_id' => $live->id]);
    $unlinked = DeviceToken::factory()->create(['user_id' => $this->seller->id, 'platform' => 'android']);
    $calls = fakeFcm();

    app(PushDispatcher::class)->sendToUser($this->seller->id, chatPush());

    expect($calls[0]['tokens'])->toEqualCanonicalizing([$current->token, $unlinked->token]);
});

it('deletes device tokens when the account is deactivated', function (): void {
    $user = User::factory()->create(['password' => Hash::make('Str0ng!Pass1')]);
    $token = DeviceToken::factory()->create(['user_id' => $user->id]);
    $otherToken = DeviceToken::factory()->create();

    Sanctum::actingAs($user, ['*']);

    postJson('/api/v1/account/deactivate', ['password' => 'Str0ng!Pass1'])
        ->assertNoContent();

    $this->assertDatabaseMissing('device_tokens', ['id' => $token->id]);
    $this->assertDatabaseHas('device_tokens', ['id' => $otherToken->id]);
});

it('refuses an iOS registration that is not an APNs device token', function (): void {
    Sanctum::actingAs($this->seller, ['*']);

    postJson('/api/v1/account/device-tokens', ['token' => 'fcm:not-an-apns-token', 'platform' => 'ios'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'VALIDATION_FAILED');

    postJson('/api/v1/account/device-tokens', ['token' => iosToken(), 'platform' => 'ios'])->assertCreated();
});

it('builds the APNs payload with the same custom keys Android gets as data', function (): void {
    $payload = app(ApnsPushSender::class)->payload(chatPush());

    expect(array_diff_key($payload, ['aps' => true, 'body' => true]))
        ->toBe(array_diff_key(chatPush()->appData(), ['body' => true]))
        ->and($payload['body'])->toBe(chatPush()->appData());
});

// ─── Partial failures and misconfiguration ─────────────────────────────

it('never puts a legacy iOS token that is not hex in an APNs URL, prunes it once and does not retry', function (): void {
    configurePushApns();
    Queue::fake();
    Http::fake();
    $legacy = DeviceToken::factory()->create(['user_id' => $this->seller->id, 'platform' => 'ios', 'token' => 'legacy/../v3/device?x=1']);
    $healthy = DeviceToken::factory()->create(['user_id' => $this->seller->id, 'platform' => 'ios', 'token' => iosToken()]);
    Http::fake(['api.push.apple.com/*' => Http::response('', 200)]);

    app(PushDispatcher::class)->sendToUser($this->seller->id, chatPush());

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/3/device/' . $healthy->token));
    Queue::assertNothingPushed();
    expect(DeviceToken::query()->pluck('id')->all())->toBe([$healthy->id]);
});

it('retries only the failed FCM chunk, never the chunk that already went out', function (): void {
    configurePushFcm();
    Queue::fake();
    DeviceToken::factory()->count(501)->create(['user_id' => $this->seller->id, 'platform' => 'android']);

    $sent = new ArrayObject;
    $messaging = Mockery::mock(Messaging::class);
    $messaging->shouldReceive('sendMulticast')->andReturnUsing(function (CloudMessage $message, array $tokens) use ($sent): MulticastSendReport {
        $sent[] = $tokens;
        if (count($sent) === 2) {
            throw new ServerUnavailable('Service unavailable');
        }

        return MulticastSendReport::withItems(array_map(fn (string $token): SendReport => SendReport::success(MessageTarget::with(MessageTarget::TOKEN, $token), ['name' => 'projects/qbazaar/messages/1']), $tokens));
    });
    app()->instance(Messaging::class, $messaging);

    app(PushDispatcher::class)->sendToUser($this->seller->id, chatPush());

    $failedToken = $sent[1][0];
    Queue::assertPushed(RetryPushDeliveryJob::class, fn (RetryPushDeliveryJob $job): bool => count($job->deviceTokenIds) === 1
        && $job->deviceTokenIds === [DeviceToken::query()->where('token', $failedToken)->value('id')]);
    expect($sent[0])->toHaveCount(500)->and($sent[1])->toHaveCount(1);
});

it('logs a broken APNs signing key once and queues no retry', function (): void {
    config()->set('services.apns', ['key_id' => 'KEY1234567', 'team_id' => 'TEAM123456', 'private_key' => 'not-a-real-key-material', 'topic' => 'com.qbazaar.app', 'environment' => 'production']);
    Queue::fake();
    Log::spy();
    Http::fake();
    DeviceToken::factory()->create(['user_id' => $this->seller->id, 'platform' => 'ios', 'token' => iosToken()]);
    DeviceToken::factory()->create(['user_id' => $this->seller->id, 'platform' => 'ios', 'token' => iosToken()]);

    app(PushDispatcher::class)->sendToUser($this->seller->id, chatPush());

    Queue::assertNothingPushed();
    Http::assertNothingSent();
    Log::shouldHaveReceived('warning')->with('push.send_failed', Mockery::on(fn (array $context): bool => $context['provider'] === 'apns' && ! str_contains(json_encode($context), 'not-a-real-key-material')))->once();
    expect(DeviceToken::query()->count())->toBe(2);
});

it('logs broken FCM credentials once and queues no retry', function (): void {
    configurePushFcm();
    Queue::fake();
    Log::spy();
    DeviceToken::factory()->count(2)->create(['user_id' => $this->seller->id, 'platform' => 'android']);
    $messaging = Mockery::mock(Messaging::class);
    $messaging->shouldReceive('sendMulticast')->once()->andThrow(new RuntimeException('Invalid service account'));
    app()->instance(Messaging::class, $messaging);

    app(PushDispatcher::class)->sendToUser($this->seller->id, chatPush());

    Queue::assertNothingPushed();
    Log::shouldHaveReceived('warning')->with('push.send_failed', Mockery::on(fn (array $context): bool => $context['provider'] === 'fcm' && $context['exceptions'] === [RuntimeException::class]))->once();
});
