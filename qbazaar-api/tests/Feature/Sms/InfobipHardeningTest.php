<?php

declare(strict_types=1);

use App\Enums\SmsProvider;
use App\Enums\SmsPurpose;
use App\Enums\SmsStatus;
use App\Jobs\Sms\PollInfobipDeliveryReportsJob;
use App\Models\SmsMessage;
use App\Notifications\Channels\TwilioSmsChannel;
use App\Notifications\OtpNotification;
use App\Services\Sms\DeliveryReportApplier;
use App\Services\Sms\InfobipSmsDriver;
use App\Services\Sms\SmsSender;
use App\Services\Sms\SmsSendException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function waitingRow(string $messageId, int $hoursAgo): SmsMessage
{
    return SmsMessage::query()->create([
        'provider' => SmsProvider::INFOBIP,
        'provider_message_id' => $messageId,
        'purpose' => SmsPurpose::OTP,
        'recipient_masked' => '+974******56',
        'recipient_hash' => str_repeat('b', 64),
        'status' => SmsStatus::SENT,
        'sent_at' => now()->subHours($hoursAgo),
    ]);
}

function runPoll(): void
{
    (new PollInfobipDeliveryReportsJob)->handle(app(InfobipSmsDriver::class), app(DeliveryReportApplier::class));
}

it('does not fail the poll job when Infobip cannot be reached, and keeps the URL out of the log', function (): void {
    useInfobip();
    waitingRow('m-1', 1);
    Http::fake(fn () => throw new ConnectionException('cURL error 28 for https://abc123.api.infobip.com/sms/3/reports'));

    $logs = capturedLogs(fn () => runPoll());

    expect($logs)->toContain('sms.poll_failed')
        ->and($logs)->not->toContain('abc123.api.infobip.com');
});

it('reports a connection problem while fetching reports as a retryable error without the URL', function (): void {
    useInfobip();
    Http::fake(fn () => throw new ConnectionException('timeout talking to https://abc123.api.infobip.com'));

    try {
        app(InfobipSmsDriver::class)->fetchReports();
        $this->fail('expected an exception');
    } catch (SmsSendException $e) {
        expect($e->errorCode)->toBe('connection_failed')
            ->and($e->retryable)->toBeTrue()
            ->and($e->description)->not->toContain('infobip.com');
    }
});

it('reads the v3 error shape: code, description and the violated fields', function (): void {
    useInfobip();
    Http::fake(['*' => Http::response([
        'errorCode' => 'BAD_REQUEST',
        'description' => 'Request cannot be processed.',
        'violations' => [['property' => 'messages[0].sender', 'violation' => 'must not be blank']],
    ], 400)]);

    $row = app(SmsSender::class);
    expect(fn () => $row->send(TEST_NUMBER, otpSms()))->toThrow(SmsSendException::class);

    $message = SmsMessage::query()->sole();
    expect($message->error_code)->toBe('http_400:BAD_REQUEST')
        ->and($message->error_description)->toContain('Request cannot be processed.')
        ->and($message->error_description)->toContain('messages[0].sender must not be blank');
});

it('still reads the older error shape as a fallback', function (): void {
    useInfobip();
    Http::fake(['*' => Http::response(['requestError' => ['serviceException' => ['messageId' => 'UNAUTHORIZED', 'text' => 'Invalid login details']]], 401)]);

    expect(fn () => app(SmsSender::class)->send(TEST_NUMBER, otpSms()))->toThrow(SmsSendException::class);

    $message = SmsMessage::query()->sole();
    expect($message->error_code)->toBe('http_401:UNAUTHORIZED')
        ->and($message->error_description)->toBe('Invalid login details');
});

it('removes a number from the v3 error text', function (): void {
    useInfobip();
    Http::fake(['*' => Http::response(['errorCode' => 'BAD_REQUEST', 'description' => 'Bad destination 97455123456'], 400)]);

    expect(fn () => app(SmsSender::class)->send(TEST_NUMBER, otpSms()))->toThrow(SmsSendException::class);

    expect(SmsMessage::query()->sole()->error_description)->not->toContain('97455123456');
});

it('sends a numeric sender ID without its plus sign', function (): void {
    useInfobip(['sender' => '+97455000111']);
    fakeInfobipAccepts();

    app(SmsSender::class)->send(TEST_NUMBER, otpSms());

    Http::assertSent(fn (Request $request): bool => $request['messages'][0]['sender'] === '97455000111');
});

it('stops asking Infobip about messages older than a day and marks them as having no report', function (): void {
    useInfobip();
    $old = waitingRow('old', 30);
    Http::fake();

    runPoll();

    Http::assertNothingSent();
    expect($old->refresh()->status)->toBe(SmsStatus::UNKNOWN)
        ->and($old->error_code)->toBe('no_report');
});

it('still polls for a message sent 23 hours ago', function (): void {
    useInfobip();
    $recent = waitingRow('recent', 23);
    Http::fake(['*' => Http::response(['results' => []])]);

    runPoll();

    Http::assertSentCount(1);
    expect($recent->refresh()->status)->toBe(SmsStatus::SENT);
});

it('lets a late delivery report settle a message that was marked as having no report', function (): void {
    $row = waitingRow('late', 30);
    $row->forceFill(['status' => SmsStatus::UNKNOWN])->save();

    app(DeliveryReportApplier::class)->apply([[
        'messageId' => 'late',
        'status' => ['groupName' => 'DELIVERED', 'name' => 'DELIVERED_TO_HANDSET'],
        'doneAt' => '2026-12-12T10:00:00.000+0000',
    ]]);

    expect($row->refresh()->status)->toBe(SmsStatus::DELIVERED);
});

it('still sends an OTP that was queued before the channel was renamed', function (): void {
    $notifiable = (new AnonymousNotifiable)->route(TwilioSmsChannel::class, TEST_NUMBER);
    $job = new SendQueuedNotifications($notifiable, new OtpNotification(TEST_NUMBER, TEST_CODE, 300), [TwilioSmsChannel::class]);

    $revived = unserialize(serialize($job));
    $revived->handle(app(ChannelManager::class));

    expect(SmsMessage::query()->count())->toBe(1);
});
