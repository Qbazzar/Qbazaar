<?php

declare(strict_types=1);

use App\Services\Sms\OutboundSms;
use App\Services\Sms\PhoneMask;
use App\Services\Sms\SmsSender;
use App\Services\Sms\SmsSendException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function assertNoSecretsIn(string $logs): void
{
    expect($logs)->not->toContain(TEST_CODE)
        ->and($logs)->not->toContain('55123456')
        ->and($logs)->not->toContain(TEST_API_KEY)
        ->and($logs)->not->toContain('QBazaar code');
}

it('masks phone numbers', function (string $phone, string $masked): void {
    expect(PhoneMask::mask($phone))->toBe($masked);
})->with([
    ['+97455123456', '+974******56'],
    ['+4915112345678', '+491********78'],
    ['123456', '******'],
]);

it('never writes the OTP, the text or the number to the log in production', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    $logs = capturedLogs(fn () => app(SmsSender::class)->send(TEST_NUMBER, otpSms()));

    expect($logs)->toContain('sms.log_driver');
    assertNoSecretsIn($logs);
});

it('shows the text in the log outside production so developers can read the code', function (): void {
    $logs = capturedLogs(fn () => app(SmsSender::class)->send(TEST_NUMBER, otpSms()));

    expect($logs)->toContain(TEST_CODE)->not->toContain('55123456');
});

it('keeps the OTP, the number and the credentials out of the log when Infobip fails', function (int $status): void {
    app()->detectEnvironment(fn (): string => 'production');
    useInfobip();
    Http::fake(['*' => Http::response(['requestError' => ['serviceException' => [
        'messageId' => 'BAD_REQUEST',
        'text' => 'Bad request for 97455123456 with ' . TEST_CODE,
    ]]], $status)]);

    $logs = capturedLogs(function (): void {
        try {
            app(SmsSender::class)->send(TEST_NUMBER, otpSms());
        } catch (SmsSendException) {
        }
    });

    expect($logs)->toContain('sms.send_failed');
    assertNoSecretsIn($logs);
})->with([400, 401, 500]);

it('keeps credentials out of the log when the connection fails', function (): void {
    useInfobip();
    Http::fake(fn () => throw new ConnectionException('timeout calling ' . TEST_API_KEY));

    $logs = capturedLogs(function (): void {
        try {
            app(SmsSender::class)->send(TEST_NUMBER, new OutboundSms('code ' . TEST_CODE));
        } catch (SmsSendException) {
        }
    });

    assertNoSecretsIn($logs);
});
