<?php

declare(strict_types=1);

use App\Enums\Language;
use App\Enums\OtpPurpose;
use App\Enums\SmsPurpose;
use App\Models\OtpCode;
use App\Models\SmsMessage;
use App\Models\TrustedDevice;
use App\Models\User;
use App\Services\Auth\DeviceFingerprintService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;

use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Cache::flush();
    config(['qbazaar.auth.new_device_check.enabled' => true]);

    $this->owner = User::factory()->create([
        'email' => 'sender@example.qa',
        'phone' => '+97455222444',
        'password' => Hash::make('Str0ng!Pass'),
        'phone_verified' => true,
        'email_verified' => false,
        'language' => Language::ENGLISH,
        'last_login_at' => Carbon::now()->subDay(),
    ]);

    TrustedDevice::query()->create([
        'user_id' => $this->owner->id,
        'device_hash' => hash('sha256', 'device-id|delivery-known-device-01'),
        'label' => 'ios',
        'last_ip' => '127.0.0.1',
        'last_used_at' => Carbon::now()->subDay(),
    ]);
});

function deliveryLogin(): TestResponse
{
    return postJson(
        '/api/v1/auth/login',
        ['identifier' => 'sender@example.qa', 'password' => 'Str0ng!Pass'],
        [DeviceFingerprintService::HEADER => 'delivery-new-device-0002'],
    );
}

it('sends the device-check text through Infobip, in the account language', function (): void {
    useInfobip();
    fakeInfobipAccepts();

    deliveryLogin()->assertStatus(202);

    Http::assertSent(function (Request $request): bool {
        $text = $request['messages'][0]['content']['text'];

        return $request['messages'][0]['destinations'][0]['to'] === '97455222444'
            && str_starts_with($text, 'Q Bazaar new-device code: ')
            && preg_match('/\d{6}/', $text) === 1;
    });

    expect(SmsMessage::query()->sole()->purpose)->toBe(SmsPurpose::DEVICE_CHECK);
});

it('texts Arabic accounts in Arabic', function (): void {
    $this->owner->forceFill(['language' => Language::ARABIC])->save();
    useInfobip();
    fakeInfobipAccepts();

    deliveryLogin()->assertStatus(202);

    Http::assertSent(fn (Request $request): bool => str_contains($request['messages'][0]['content']['text'], 'رمز دخول جهاز جديد'));
});

it('fails closed with a clear 503 and takes the code back when the SMS cannot go out', function (): void {
    useInfobip(['api_key' => null]);

    deliveryLogin()
        ->assertStatus(503)
        ->assertJsonPath('error.code', 'AUTH_017');

    expect(PersonalAccessToken::query()->count())->toBe(0)
        ->and(OtpCode::query()->where('purpose', OtpPurpose::NEW_DEVICE)->whereNull('used_at')->count())->toBe(0);

    // The cooldown is lifted too: the person is not made to wait for a text that never left.
    deliveryLogin()->assertStatus(503);
});

it('fails closed when the provider rejects the message', function (): void {
    useInfobip();
    Http::fake(fn () => Http::response(['messages' => [['status' => ['groupName' => 'REJECTED', 'name' => 'REJECTED_NOT_ENOUGH_CREDITS', 'description' => 'No credit']]]]));

    deliveryLogin()->assertStatus(503)->assertJsonPath('error.code', 'AUTH_017');

    expect(PersonalAccessToken::query()->count())->toBe(0);
});

it('does not pretend to send from the log driver in production', function (): void {
    config(['services.sms.driver' => 'log']);
    app()->instance('env', 'production');

    deliveryLogin()->assertStatus(503)->assertJsonPath('error.code', 'AUTH_017');

    expect(SmsMessage::query()->count())->toBe(0);
});

it('falls back to email when the SMS cannot be sent', function (): void {
    $this->owner->forceFill(['email_verified' => true])->save();
    config(['mail.default' => 'array']);
    useInfobip(['api_key' => null]);

    deliveryLogin()
        ->assertStatus(202)
        ->assertJsonPath('data.channel', 'email')
        ->assertJsonPath('data.sent_to', 's***@example.qa');

    $mail = collect(app('mail.manager')->mailer('array')->getSymfonyTransport()->messages())->last();
    $body = $mail->getOriginalMessage()->getTextBody();

    expect($body)->toMatch('/\b\d{6}\b/');
    expect(SmsMessage::query()->sole()->status->value)->toBe('failed');
});

it('stays closed when neither the SMS nor the email can go out', function (): void {
    $this->owner->forceFill(['email_verified' => true])->save();
    config(['mail.default' => 'log', 'services.sms.driver' => 'log']);
    app()->instance('env', 'production');

    deliveryLogin()->assertStatus(503)->assertJsonPath('error.code', 'AUTH_017');

    expect(PersonalAccessToken::query()->count())->toBe(0)
        ->and(OtpCode::query()->where('purpose', OtpPurpose::NEW_DEVICE)->whereNull('used_at')->count())->toBe(0);
});

it('does not count failed sends toward the hourly ceiling', function (): void {
    config(['qbazaar.otp.max_per_hour' => 2]);
    useInfobip(['api_key' => null]);

    foreach (range(1, 4) as $attempt) {
        deliveryLogin()->assertStatus(503)->assertJsonPath('error.code', 'AUTH_017');
    }

    expect(OtpCode::query()->where('purpose', OtpPurpose::NEW_DEVICE)->count())->toBe(0);
});

it('treats any failure of the sender as a closed door, not a server error', function (): void {
    useInfobip();
    Http::fake(fn () => throw new RuntimeException('socket closed'));

    deliveryLogin()->assertStatus(503)->assertJsonPath('error.code', 'AUTH_017');
});
