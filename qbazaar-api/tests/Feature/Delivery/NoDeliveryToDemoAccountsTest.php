<?php

declare(strict_types=1);

use App\Enums\SmsStatus;
use App\Models\SmsMessage;
use App\Models\User;
use App\Notifications\Channels\SmsChannel;
use App\Notifications\OtpNotification;
use App\Services\Settings\IntegrationTester;
use App\Services\Sms\OutboundSms;
use App\Services\Sms\SmsSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Mailable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

class DemoGuardProbeNotification extends Notification
{
    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Probe')->line('Hello');
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return ['probe' => 'yes'];
    }
}

class DemoGuardProbeMailable extends Mailable
{
    public function build(): static
    {
        return $this->subject('Probe')->html('<p>Hello</p>');
    }
}

function sentMessages(): array
{
    $transport = Mail::mailer('array')->getSymfonyTransport();

    return $transport->messages()->all();
}

function recipientsOf(array $messages): array
{
    return collect($messages)->flatMap(fn ($m) => collect($m->getOriginalMessage()->getTo())
        ->merge($m->getOriginalMessage()->getCc())->merge($m->getOriginalMessage()->getBcc())
        ->map(fn ($a) => $a->getAddress()))->values()->all();
}

beforeEach(function (): void {
    config(['mail.default' => 'array']);
    Http::fake();
});

it('sends no email to a demo account but still stores its in-app notification', function (): void {
    $demo = User::factory()->create(['email' => 'seller1@demo.qbazaar.qa']);

    $demo->notify(new DemoGuardProbeNotification);

    expect(sentMessages())->toHaveCount(0)
        ->and($demo->notifications()->count())->toBe(1);
});

it('still sends the same notification by email and in-app to a real user', function (): void {
    $real = User::factory()->create(['email' => 'buyer@example.com']);

    $real->notify(new DemoGuardProbeNotification);

    expect(recipientsOf(sentMessages()))->toBe(['buyer@example.com'])
        ->and($real->notifications()->count())->toBe(1);
});

it('keeps only the real people on a message with To, Cc and Bcc', function (): void {
    Mail::mailer('array')->to(['a@demo.qbazaar.qa', 'real-to@example.com'])
        ->cc(['b@DEMO.qbazaar.qa', 'real-cc@example.com'])
        ->bcc(['c@demo.qbazaar.qa', 'real-bcc@example.com'])
        ->send(new DemoGuardProbeMailable);

    expect(recipientsOf(sentMessages()))->toBe(['real-to@example.com', 'real-cc@example.com', 'real-bcc@example.com']);
});

it('drops a queued mailable for a demo account when the worker sends it', function (): void {
    Mail::mailer('array')->to('seller2@demo.qbazaar.qa')->queue(new DemoGuardProbeMailable);

    expect(sentMessages())->toHaveCount(0);
});

it('sends a queued mailable to a real address', function (): void {
    Mail::mailer('array')->to('buyer@example.com')->queue(new DemoGuardProbeMailable);

    expect(recipientsOf(sentMessages()))->toBe(['buyer@example.com']);
});

it('sends to demo accounts again when the guard is switched off', function (): void {
    config(['services.demo_guard.enabled' => false]);

    Mail::mailer('array')->to('seller@demo.qbazaar.qa')->send(new DemoGuardProbeMailable);

    expect(recipientsOf(sentMessages()))->toBe(['seller@demo.qbazaar.qa']);
});

it('makes no provider call for a demo seller and logs it as skipped, not failed', function (): void {
    URL::forceRootUrl('https://api.qbazaar.qa');
    config(['services.sms.driver' => 'infobip', 'services.infobip' => [
        'base_url' => 'https://abc123.api.infobip.com', 'auth_mode' => 'api_key', 'api_key' => 'k-1', 'sender' => 'QBazaar',
    ]]);
    User::factory()->create(['email' => 'seller3@demo.qbazaar.qa', 'phone' => '+97455000321']);
    $notifiable = (new AnonymousNotifiable)->route(SmsChannel::class, '+97455000321');

    app(SmsChannel::class)->send($notifiable, new OtpNotification('+97455000321', '482913', 300));

    Http::assertNothingSent();
    $row = SmsMessage::query()->sole();
    expect($row->status)->toBe(SmsStatus::SKIPPED_DEMO)
        ->and($row->error_code)->toBe('demo_account');
});

it('still sends an SMS to a real number', function (): void {
    URL::forceRootUrl('https://api.qbazaar.qa');
    config(['services.sms.driver' => 'infobip', 'services.infobip' => [
        'base_url' => 'https://abc123.api.infobip.com', 'auth_mode' => 'api_key', 'api_key' => 'k-1', 'sender' => 'QBazaar',
    ]]);
    User::factory()->create(['email' => 'buyer@example.com', 'phone' => '+97455000322']);
    Http::fake(fn ($request) => Http::response(['messages' => [[
        'messageId' => $request['messages'][0]['destinations'][0]['messageId'],
        'status' => ['groupName' => 'PENDING', 'name' => 'PENDING_ACCEPTED'],
    ]]]));

    $row = app(SmsSender::class)->send('+97455000322', new OutboundSms('Hi'));

    Http::assertSentCount(1);
    expect($row->status)->toBe(SmsStatus::SENT);
});

it('still delivers the admin test email and test SMS to the numbers typed', function (): void {
    app(IntegrationTester::class)->sendEmail('owner@example.com');
    expect(recipientsOf(sentMessages()))->toBe(['owner@example.com']);

    $row = app(SmsSender::class)->send('+97455000999', new OutboundSms('Test'));
    expect($row->status)->not->toBe(SmsStatus::SKIPPED_DEMO);
});
