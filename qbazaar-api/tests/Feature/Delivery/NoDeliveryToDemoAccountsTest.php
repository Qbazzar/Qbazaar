<?php

declare(strict_types=1);

use App\Enums\SmsProvider;
use App\Enums\SmsPurpose;
use App\Enums\SmsStatus;
use App\Jobs\Sms\PollInfobipDeliveryReportsJob;
use App\Models\SmsMessage;
use App\Models\User;
use App\Notifications\Channels\SmsChannel;
use App\Notifications\OtpNotification;
use App\Services\Settings\IntegrationTester;
use App\Services\Sms\DeliveryReportApplier;
use App\Services\Sms\DemoRecipientGuard;
use App\Services\Sms\InfobipSmsDriver;
use App\Services\Sms\OutboundSms;
use App\Services\Sms\SmsSender;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Mailable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

use function Pest\Laravel\actingAs;

use Spatie\Activitylog\Models\Activity;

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

function superAdmin(): User
{
    test()->seed(RolesAndPermissionsSeeder::class);
    $admin = User::factory()->create(['email' => 'owner@example.com']);
    $admin->assignRole('super_admin');

    return $admin;
}

it('tells the admin the test email was not sent when the recipient is a demo address', function (): void {
    $admin = superAdmin();

    actingAs($admin)->post('/admin/settings/test-email', ['test_email' => 'seller@demo.qbazaar.qa'])
        ->assertSessionHasErrors(['test_email' => __('admin.integrations.test_email_demo')]);

    expect(sentMessages())->toHaveCount(0);
});

it('tells a demo-account admin the test email was not sent to their own address', function (): void {
    $admin = superAdmin();
    $admin->forceFill(['email' => 'admin@demo.qbazaar.qa'])->save();

    actingAs($admin)->post('/admin/settings/test-email')
        ->assertSessionHasErrors(['test_email' => __('admin.integrations.test_email_demo')]);
});

it('sends the test email to the typed real address and records it in the audit log', function (): void {
    $admin = superAdmin();

    actingAs($admin)->post('/admin/settings/test-email', ['test_email' => 'real@example.org'])
        ->assertSessionHasNoErrors()->assertSessionHas('status');

    expect(recipientsOf(sentMessages()))->toBe(['real@example.org'])
        ->and(Activity::query()->where('event', 'test_email')->count())->toBe(1);
});

it('sends the test email to the admin own address when none is typed', function (): void {
    actingAs(superAdmin())->post('/admin/settings/test-email')->assertSessionHasNoErrors();

    expect(recipientsOf(sentMessages()))->toBe(['owner@example.com']);
});

it('rejects a test email recipient that is not an email address', function (): void {
    actingAs(superAdmin())->post('/admin/settings/test-email', ['test_email' => 'nope'])->assertSessionHasErrors('test_email');
});

it('still blocks the made-up number of a soft-deleted demo user', function (): void {
    config(['services.sms.driver' => 'log']);
    $demo = User::factory()->create(['email' => 'gone@demo.qbazaar.qa', 'phone' => '+97455000555']);
    $demo->delete();

    $row = app(SmsSender::class)->send('+97455000555', new OutboundSms('Hi'));

    expect($row->status)->toBe(SmsStatus::SKIPPED_DEMO);
});

it('removes a demo address that is only in Bcc and keeps the real To', function (): void {
    Mail::mailer('array')->to('real@example.com')->bcc('hidden@demo.qbazaar.qa')->send(new DemoGuardProbeMailable);

    expect(recipientsOf(sentMessages()))->toBe(['real@example.com']);
});

it('cancels a message whose only recipient is a Bcc demo address', function (): void {
    Mail::mailer('array')->bcc('hidden@demo.qbazaar.qa')->send(new DemoGuardProbeMailable);

    expect(sentMessages())->toHaveCount(0);
});

function skippedDemoRow(): SmsMessage
{
    return SmsMessage::query()->create([
        'provider' => SmsProvider::INFOBIP,
        'provider_message_id' => 'skip-1',
        'purpose' => SmsPurpose::OTP,
        'recipient_masked' => '+974******55',
        'recipient_hash' => str_repeat('c', 64),
        'status' => SmsStatus::SKIPPED_DEMO,
        'sent_at' => now()->subMinutes(2),
    ]);
}

it('keeps a skipped demo row untouched when a delivery report arrives', function (): void {
    $row = skippedDemoRow();

    app(DeliveryReportApplier::class)->apply([['messageId' => 'skip-1', 'status' => ['groupName' => 'DELIVERED', 'name' => 'X']]]);

    expect($row->refresh()->status)->toBe(SmsStatus::SKIPPED_DEMO);
});

it('does not poll Infobip because of a skipped demo row', function (): void {
    skippedDemoRow();
    Http::fake();

    (new PollInfobipDeliveryReportsJob)->handle(app(InfobipSmsDriver::class), app(DeliveryReportApplier::class));

    Http::assertNothingSent();
});

it('keeps the guard on unless the setting is explicitly false, 0, off or no', function (mixed $raw, bool $expected): void {
    expect(DemoRecipientGuard::switchedOn($raw))->toBe($expected);
})->with([[null, true], ['', true], ['  ', true], ['true', true], ['1', true], ['false', false], ['FALSE', false], ['0', false], ['off', false], ['no', false]]);

it('ships the guard switched on by default', function (): void {
    expect(config('services.demo_guard.enabled'))->toBeTrue();
});
