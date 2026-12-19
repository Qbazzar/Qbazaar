<?php

declare(strict_types=1);

use App\Enums\SmsProvider;
use App\Enums\SmsPurpose;
use App\Enums\SmsStatus;
use App\Jobs\Sms\PollInfobipDeliveryReportsJob;
use App\Models\SmsMessage;
use App\Services\Sms\DeliveryReportApplier;
use App\Services\Sms\InfobipSmsDriver;
use App\Services\Sms\InfobipWebhookSecret;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\artisan;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

function sentRow(string $messageId = 'msg-1', array $overrides = []): SmsMessage
{
    return SmsMessage::query()->create(array_merge([
        'provider' => SmsProvider::INFOBIP,
        'provider_message_id' => $messageId,
        'purpose' => SmsPurpose::OTP,
        'recipient_masked' => '+974******56',
        'recipient_hash' => str_repeat('a', 64),
        'status' => SmsStatus::SENT,
        'sent_at' => now()->subMinutes(2),
    ], $overrides));
}

/**
 * @return array{results: list<array<string, mixed>>}
 */
function deliveredReport(string $messageId = 'msg-1', string $doneAt = '2026-12-12T10:00:00.000+0000'): array
{
    return ['results' => [[
        'messageId' => $messageId,
        'status' => ['groupId' => 3, 'groupName' => 'DELIVERED', 'id' => 5, 'name' => 'DELIVERED_TO_HANDSET'],
        'error' => ['groupId' => 0, 'groupName' => 'OK', 'id' => 0, 'name' => 'NO_ERROR', 'description' => 'No Error', 'permanent' => false],
        'doneAt' => $doneAt,
    ]]];
}

function webhookPath(?string $secret = null): string
{
    return '/api/v1/webhooks/sms/infobip/' . ($secret ?? app(InfobipWebhookSecret::class)->value());
}

it('marks the message delivered when Infobip calls the webhook with the right secret', function (): void {
    $row = sentRow();

    postJson(webhookPath(), deliveredReport())->assertOk();

    $row->refresh();
    expect($row->status)->toBe(SmsStatus::DELIVERED)
        ->and($row->delivered_at?->toIso8601String())->toBe('2026-12-12T10:00:00+00:00');
});

it('stores doneAt in the app timezone when Infobip sends an offset', function (): void {
    $row = sentRow();

    postJson(webhookPath(), deliveredReport('msg-1', '2026-12-19T16:29:39.000+0300'))->assertOk();

    expect($row->refresh()->delivered_at?->format('Y-m-d H:i:s'))->toBe('2026-12-19 13:29:39');
});

it('hides the webhook from callers with a wrong secret', function (string $secret): void {
    $row = sentRow();

    postJson(webhookPath($secret), deliveredReport())->assertNotFound();

    expect($row->refresh()->status)->toBe(SmsStatus::SENT);
})->with(['wrong', 'abc123', str_repeat('a', 40)]);

it('needs no CSRF token, session or login for the webhook', function (): void {
    sentRow();

    $this->withHeaders(['Accept' => 'application/json'])->post(webhookPath(), deliveredReport())->assertOk();
});

it('derives a different secret for another install key', function (): void {
    $first = app(InfobipWebhookSecret::class)->value();
    config(['app.key' => 'base64:' . base64_encode(random_bytes(32))]);

    expect(app(InfobipWebhookSecret::class)->value())->not->toBe($first)
        ->and(strlen($first))->toBe(40)
        ->and(app(InfobipWebhookSecret::class)->matches($first))->toBeFalse();
});

it('ignores a repeated delivery report', function (): void {
    $row = sentRow();
    postJson(webhookPath(), deliveredReport())->assertOk();
    $firstDelivery = $row->refresh()->delivered_at;

    postJson(webhookPath(), deliveredReport('msg-1', '2026-12-12T11:30:00.000+0000'))->assertOk();

    expect($row->refresh()->status)->toBe(SmsStatus::DELIVERED)
        ->and($row->delivered_at?->equalTo($firstDelivery))->toBeTrue();
});

it('never moves a delivered message back when a late pending report arrives', function (): void {
    $row = sentRow();
    postJson(webhookPath(), deliveredReport())->assertOk();

    postJson(webhookPath(), ['results' => [['messageId' => 'msg-1', 'status' => ['groupName' => 'PENDING', 'name' => 'PENDING_ENROUTE']]]])->assertOk();

    expect($row->refresh()->status)->toBe(SmsStatus::DELIVERED);
});

it('records why an undeliverable message failed without keeping a phone number', function (): void {
    $row = sentRow();

    postJson(webhookPath(), ['results' => [[
        'messageId' => 'msg-1',
        'status' => ['groupName' => 'UNDELIVERABLE', 'name' => 'UNDELIVERABLE_NOT_DELIVERED'],
        'error' => ['name' => 'EC_ABSENT_SUBSCRIBER', 'description' => 'Absent subscriber 97455123456'],
    ]]])->assertOk();

    $row->refresh();
    expect($row->status)->toBe(SmsStatus::FAILED)
        ->and($row->error_code)->toBe('EC_ABSENT_SUBSCRIBER')
        ->and($row->error_description)->toBe('Absent subscriber [number]');
});

it('ignores reports for messages it does not know and malformed bodies', function (): void {
    $row = sentRow();

    postJson(webhookPath(), deliveredReport('someone-elses'))->assertOk();
    postJson(webhookPath(), ['results' => 'nope'])->assertOk();
    postJson(webhookPath(), ['results' => [['no' => 'id'], 'text']])->assertOk();

    expect($row->refresh()->status)->toBe(SmsStatus::SENT);
});

it('matches a report that beat the sender by the row id we passed as messageId', function (): void {
    $row = sentRow('pending-id', ['status' => SmsStatus::PENDING, 'provider_message_id' => null]);

    app(DeliveryReportApplier::class)->apply(deliveredReport($row->id)['results']);

    expect($row->refresh()->status)->toBe(SmsStatus::DELIVERED);
});

it('rate limits the webhook per address', function (): void {
    foreach (range(1, 120) as $_) {
        postJson(webhookPath('wrong'), [])->assertNotFound();
    }

    postJson(webhookPath('wrong'), [])->assertStatus(429);
});

it('polls the v3 reports endpoint when messages are still waiting and applies them', function (): void {
    useInfobip();
    $row = sentRow();
    Http::fake(['*' => Http::response(deliveredReport())]);

    (new PollInfobipDeliveryReportsJob)->handle(app(InfobipSmsDriver::class), app(DeliveryReportApplier::class));

    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
        && str_starts_with($request->url(), 'https://abc123.api.infobip.com/sms/3/reports')
        && $request->header('Authorization') === ['App ' . TEST_API_KEY]);
    expect($row->refresh()->status)->toBe(SmsStatus::DELIVERED);
});

it('does not call Infobip when no message is waiting for a report', function (): void {
    useInfobip();
    sentRow('old', ['sent_at' => now()->subDays(3)]);
    sentRow('done', ['status' => SmsStatus::DELIVERED]);
    Http::fake();

    (new PollInfobipDeliveryReportsJob)->handle(app(InfobipSmsDriver::class), app(DeliveryReportApplier::class));

    Http::assertNothingSent();
});

it('survives an Infobip outage while polling', function (): void {
    useInfobip();
    $row = sentRow();
    Http::fake(['*' => Http::response('down', 503)]);

    (new PollInfobipDeliveryReportsJob)->handle(app(InfobipSmsDriver::class), app(DeliveryReportApplier::class));

    expect($row->refresh()->status)->toBe(SmsStatus::SENT);
});

it('schedules the poll fallback', function (): void {
    artisan('schedule:list')->expectsOutputToContain('sms.poll-infobip-reports');
});

it('prunes SMS history after 90 days', function (): void {
    $old = sentRow('old-1');
    $old->forceFill(['created_at' => now()->subDays(91)])->save();
    $recent = sentRow('recent-1');

    (new SmsMessage)->pruneAll();

    expect(SmsMessage::query()->pluck('id')->all())->toBe([$recent->id]);
});
