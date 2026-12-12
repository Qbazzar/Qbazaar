<?php

declare(strict_types=1);

use App\Enums\SmsPurpose;
use App\Enums\SmsStatus;
use App\Models\SmsMessage;
use App\Notifications\Channels\SmsChannel;
use App\Notifications\OtpNotification;
use App\Services\Sms\OutboundSms;
use App\Services\Sms\SmsSender;
use App\Services\Sms\SmsSendException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

function sendOtpThroughChannel(): void
{
    $notifiable = (new AnonymousNotifiable)->route(SmsChannel::class, TEST_NUMBER);

    app(SmsChannel::class)->send($notifiable, new OtpNotification(TEST_NUMBER, TEST_CODE, 300));
}

it('posts the message to the v3 endpoint of the account host with the API key', function (): void {
    useInfobip();
    fakeInfobipAccepts();

    $row = app(SmsSender::class)->send(TEST_NUMBER, otpSms());

    Http::assertSent(function (Request $request) use ($row): bool {
        $message = $request['messages'][0];

        return $request->method() === 'POST'
            && $request->url() === 'https://abc123.api.infobip.com/sms/3/messages'
            && $request->header('Authorization') === ['App ' . TEST_API_KEY]
            && $message['sender'] === 'QBazaar'
            && $message['destinations'][0]['to'] === '97455123456'
            && $message['destinations'][0]['messageId'] === $row->id
            && $message['content']['text'] === otpSms()->body
            && str_starts_with($message['webhooks']['delivery']['url'], 'https://api.qbazaar.qa/api/v1/webhooks/sms/infobip/')
            && $message['webhooks']['contentType'] === 'application/json';
    });
    expect($row->status)->toBe(SmsStatus::SENT)
        ->and($row->provider_message_id)->toBe($row->id)
        ->and($row->sent_at)->not->toBeNull();
});

it('authenticates with the portal username and password in basic mode', function (): void {
    useInfobip(['auth_mode' => 'basic', 'api_key' => null, 'username' => 'portal-user', 'password' => 'portal-pass']);
    fakeInfobipAccepts();

    app(SmsSender::class)->send(TEST_NUMBER, otpSms());

    Http::assertSent(fn (Request $request): bool => $request->header('Authorization') === ['Basic ' . base64_encode('portal-user:portal-pass')]);
});

it('tolerates a trailing slash on the base URL', function (): void {
    useInfobip(['base_url' => 'https://abc123.api.infobip.com/']);
    fakeInfobipAccepts();

    app(SmsSender::class)->send(TEST_NUMBER, otpSms());

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://abc123.api.infobip.com/sms/3/messages');
});

it('leaves the callback out when the API is not served over https', function (): void {
    useInfobip();
    URL::forceRootUrl('http://localhost');
    URL::forceScheme('http');
    fakeInfobipAccepts();

    app(SmsSender::class)->send(TEST_NUMBER, otpSms());

    Http::assertSent(fn (Request $request): bool => ! isset($request['messages'][0]['webhooks']));
});

it('does not retry when Infobip rejects the credentials and records the provider code', function (): void {
    useInfobip();
    Http::fake(['*' => Http::response(['requestError' => ['serviceException' => ['messageId' => 'UNAUTHORIZED', 'text' => 'Invalid login details']]], 401)]);

    sendOtpThroughChannel();

    Http::assertSentCount(1);
    $row = SmsMessage::query()->sole();
    expect($row->status)->toBe(SmsStatus::FAILED)
        ->and($row->error_code)->toBe('http_401:UNAUTHORIZED')
        ->and($row->error_description)->toBe('Invalid login details');
});

it('does not retry a bad request either', function (): void {
    useInfobip();
    Http::fake(['*' => Http::response(['requestError' => ['serviceException' => ['messageId' => 'BAD_REQUEST', 'text' => 'Bad destination 97455123456']]], 400)]);

    sendOtpThroughChannel();

    $row = SmsMessage::query()->sole();
    expect($row->error_code)->toBe('http_400:BAD_REQUEST')
        ->and($row->error_description)->not->toContain('97455123456');
});

it('lets the queue retry when Infobip has a server error', function (int $status): void {
    useInfobip();
    Http::fake(['*' => Http::response('upstream down', $status)]);

    expect(fn () => sendOtpThroughChannel())->toThrow(SmsSendException::class);

    $row = SmsMessage::query()->sole();
    expect($row->status)->toBe(SmsStatus::FAILED)
        ->and($row->error_code)->toBe('http_' . $status);
})->with([500, 502, 503, 429]);

it('lets the queue retry when Infobip does not answer in time', function (): void {
    useInfobip();
    Http::fake(fn () => throw new ConnectionException('cURL error 28: timed out for https://abc123.api.infobip.com key ' . TEST_API_KEY));

    try {
        sendOtpThroughChannel();
        $this->fail('The channel should rethrow so the queue retries.');
    } catch (SmsSendException $e) {
        expect($e->retryable)->toBeTrue()->and($e->errorCode)->toBe('connection_failed')
            ->and($e->description)->not->toContain(TEST_API_KEY)->not->toContain('infobip.com');
    }
});

it('treats a message Infobip accepts but rejects at once as a final failure', function (): void {
    useInfobip();
    Http::fake(['*' => Http::response(['messages' => [[
        'messageId' => 'x',
        'status' => ['groupName' => 'REJECTED', 'name' => 'REJECTED_SENDER', 'description' => 'Sender not allowed'],
    ]]], 200)]);

    sendOtpThroughChannel();

    $row = SmsMessage::query()->sole();
    expect($row->status)->toBe(SmsStatus::FAILED)->and($row->error_code)->toBe('rejected:REJECTED_SENDER');
});

it('fails without calling Infobip when it is not fully configured', function (array $missing): void {
    useInfobip($missing);
    Http::fake();

    sendOtpThroughChannel();

    Http::assertNothingSent();
    expect(SmsMessage::query()->sole()->error_code)->toBe('not_configured');
})->with([
    'no base url' => [['base_url' => null]],
    'plain http base url' => [['base_url' => 'http://abc123.api.infobip.com']],
    'no sender' => [['sender' => null]],
    'no api key' => [['api_key' => null]],
    'basic without password' => [['auth_mode' => 'basic', 'username' => 'u', 'password' => null]],
]);

it('refuses a destination that is not an international number', function (): void {
    useInfobip();
    Http::fake();

    expect(fn () => app(SmsSender::class)->send('55123456', otpSms()))->toThrow(SmsSendException::class, 'invalid_destination');

    Http::assertNothingSent();
});

it('records one row per attempt with a masked recipient and no message text', function (): void {
    useInfobip();
    fakeInfobipAccepts();

    $row = app(SmsSender::class)->send(TEST_NUMBER, new OutboundSms('code ' . TEST_CODE, SmsPurpose::DEVICE_CHECK));

    $stored = json_encode(SmsMessage::query()->sole()->getAttributes());
    expect($row->purpose)->toBe(SmsPurpose::DEVICE_CHECK)
        ->and($row->recipient_masked)->toBe('+974******56')
        ->and($stored)->not->toContain(TEST_CODE)->not->toContain('55123456')
        ->and($row->recipient_hash)->toHaveLength(64)->not->toContain('5512');
});
