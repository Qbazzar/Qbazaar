<?php

declare(strict_types=1);

use App\Enums\IntegrationSetting;
use App\Enums\OtpPurpose;
use App\Enums\SmsProvider;
use App\Models\SmsMessage;
use App\Models\User;
use App\Notifications\Channels\SmsChannel;
use App\Notifications\OtpNotification;
use App\Services\Settings\IntegrationConfigApplier;
use App\Services\Settings\IntegrationSettings;
use App\Services\Sms\InfobipSmsDriver;
use App\Services\Sms\LogSmsDriver;
use App\Services\Sms\OutboundSms;
use App\Services\Sms\SmsDriverManager;
use App\Services\Sms\SmsSender;
use App\Services\Sms\TwilioSmsDriver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Mockery;
use RuntimeException;
use stdClass;
use Throwable;
use Twilio\Rest\Client as TwilioClient;

uses(RefreshDatabase::class);

function configureTwilio(): void
{
    config([
        'services.twilio.sid' => 'AC' . str_repeat('a', 32),
        'services.twilio.token' => 'twilio-token',
        'services.twilio.from' => '+97440000000',
        'services.twilio.messaging_service_sid' => null,
    ]);
}

/** A stand-in for the Twilio SDK client that records what would be sent. */
function fakeTwilioClient(?Throwable $failure = null): object
{
    $messages = new class($failure)
    {
        /** @var list<array{string, array<string, mixed>}> */
        public array $sent = [];

        public function __construct(private readonly ?Throwable $failure) {}

        /**
         * @param array<string, mixed> $options
         */
        public function create(string $to, array $options): object
        {
            if ($this->failure !== null) {
                throw $this->failure;
            }

            $this->sent[] = [$to, $options];

            return (object) ['sid' => 'SM' . str_repeat('b', 32)];
        }
    };

    $client = Mockery::mock(TwilioClient::class);
    $client->shouldReceive('__get')->with('messages')->andReturn($messages);
    $driver = new class($client) extends TwilioSmsDriver
    {
        public function __construct(private readonly object $client) {}

        protected function client(): TwilioClient
        {
            return $this->client;
        }
    };
    app()->instance(TwilioSmsDriver::class, $driver);

    return $messages;
}

it('only logs when no SMS provider is configured', function (): void {
    expect(app(SmsDriverManager::class)->resolve())->toBeInstanceOf(LogSmsDriver::class);
});

it('keeps using Twilio when it is configured and no provider is picked', function (): void {
    configureTwilio();

    expect(app(SmsDriverManager::class)->resolve())->toBeInstanceOf(TwilioSmsDriver::class);
});

it('uses Infobip once the owner picks it, even when Twilio is configured', function (): void {
    configureTwilio();
    config(['services.sms.driver' => 'infobip']);

    expect(app(SmsDriverManager::class)->resolve())->toBeInstanceOf(InfobipSmsDriver::class);
});

it('only logs when the owner picks log, even when Twilio is configured', function (): void {
    configureTwilio();
    config(['services.sms.driver' => 'log']);

    expect(app(SmsDriverManager::class)->resolve())->toBeInstanceOf(LogSmsDriver::class);
});

it('falls back to logging when Twilio is picked but not configured', function (): void {
    config(['services.sms.driver' => 'twilio']);

    expect(app(SmsDriverManager::class)->resolve())->toBeInstanceOf(LogSmsDriver::class);
});

it('treats the automatic setting as no choice', function (): void {
    $admin = User::factory()->create();
    app(IntegrationSettings::class)->put(IntegrationSetting::SMS_PROVIDER, 'auto', $admin);
    app(IntegrationConfigApplier::class)->apply();

    expect(config('services.sms.driver'))->toBeNull()
        ->and(app(SmsDriverManager::class)->resolve())->toBeInstanceOf(LogSmsDriver::class);
});

it('applies the SMS provider and Infobip settings saved in the admin', function (): void {
    $admin = User::factory()->create();
    $settings = app(IntegrationSettings::class);
    $settings->put(IntegrationSetting::SMS_PROVIDER, 'infobip', $admin);
    $settings->put(IntegrationSetting::SMS_INFOBIP_BASE_URL, 'https://abc123.api.infobip.com', $admin);
    $settings->put(IntegrationSetting::SMS_INFOBIP_AUTH_MODE, 'basic', $admin);
    $settings->put(IntegrationSetting::SMS_INFOBIP_USERNAME, 'portal-user', $admin);
    $settings->put(IntegrationSetting::SMS_INFOBIP_PASSWORD, 'portal-pass', $admin);
    $settings->put(IntegrationSetting::SMS_INFOBIP_SENDER, 'QBazaar', $admin);
    app(IntegrationConfigApplier::class)->apply();

    expect(config('services.sms.driver'))->toBe('infobip')
        ->and(config('services.infobip.base_url'))->toBe('https://abc123.api.infobip.com')
        ->and(config('services.infobip.auth_mode'))->toBe('basic')
        ->and(config('services.infobip.username'))->toBe('portal-user')
        ->and(config('services.infobip.password'))->toBe('portal-pass')
        ->and(app(InfobipSmsDriver::class)->isConfigured())->toBeTrue();
});

it('sends through Twilio exactly as before with a from number', function (): void {
    configureTwilio();
    $twilio = fakeTwilioClient();

    $row = app(SmsSender::class)->send(TEST_NUMBER, otpSms());

    expect($twilio->sent)->toHaveCount(1)
        ->and($twilio->sent[0][0])->toBe(TEST_NUMBER)
        ->and($twilio->sent[0][1])->toBe(['from' => '+97440000000', 'body' => otpSms()->body])
        ->and($row->provider)->toBe(SmsProvider::TWILIO)
        ->and($row->provider_message_id)->toStartWith('SM');
});

it('sends through the Twilio messaging service when one is set', function (): void {
    configureTwilio();
    config(['services.twilio.messaging_service_sid' => 'MG' . str_repeat('c', 32)]);
    $twilio = fakeTwilioClient();

    app(SmsSender::class)->send(TEST_NUMBER, otpSms());

    expect($twilio->sent[0][1])->toHaveKey('messagingServiceSid')->not->toHaveKey('from');
});

it('swallows a Twilio failure instead of crashing or retrying the OTP', function (): void {
    configureTwilio();
    fakeTwilioClient(new RuntimeException('boom for ' . TEST_NUMBER));

    $notifiable = (new AnonymousNotifiable)->route(SmsChannel::class, TEST_NUMBER);
    $notification = new OtpNotification(TEST_NUMBER, TEST_CODE, 300);

    app(SmsChannel::class)->send($notifiable, $notification);

    $row = SmsMessage::query()->sole();
    expect($row->status->value)->toBe('failed')
        ->and($row->error_code)->toBe('twilio_error')
        ->and(json_encode($row->getAttributes()))->not->toContain('55123456');
});

it('sends the OTP through the selected provider when the queue runs it', function (): void {
    useInfobip();
    fakeInfobipAccepts();

    Notification::route(SmsChannel::class, TEST_NUMBER)->notify(new OtpNotification(TEST_NUMBER, TEST_CODE, 300));

    Http::assertSentCount(1);
    expect(SmsMessage::query()->sole()->provider)->toBe(SmsProvider::INFOBIP);
});

it('keeps OTP texts short enough for one SMS in English and Arabic', function (): void {
    $arabic = __('auth.otp.sms.body', ['code' => TEST_CODE, 'minutes' => 10], 'ar');
    $english = __('auth.otp.sms.body', ['code' => TEST_CODE, 'minutes' => 10], 'en');

    expect(mb_strlen($arabic))->toBeLessThanOrEqual(70)
        ->and(mb_strlen($english))->toBeLessThanOrEqual(70)
        ->and($arabic)->toContain(TEST_CODE)
        ->and($english)->toContain(TEST_CODE);
});

it('puts the OTP on its own queue with a short retry ladder', function (): void {
    $notification = new OtpNotification(TEST_NUMBER, TEST_CODE, 300);

    expect($notification->viaQueues())->toBe([SmsChannel::class => 'otp'])
        ->and($notification->tries)->toBe(3)
        ->and($notification->backoff)->toBe([2, 5])
        ->and($notification->timeout)->toBeLessThanOrEqual(20);
});

it('labels the new-device OTP as a device check in the SMS log', function (): void {
    $sms = (new OtpNotification(TEST_NUMBER, TEST_CODE, 300, OtpPurpose::NEW_DEVICE))->toSms(new stdClass);

    expect($sms)->toBeInstanceOf(OutboundSms::class)
        ->and($sms->purpose->value)->toBe('device_check');
});
