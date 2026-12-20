<?php

declare(strict_types=1);

use App\Actions\Account\DeactivateAccountAction;
use App\Actions\Auth\ResetPasswordAction;
use App\Enums\OtpPurpose;
use App\Enums\SocialProvider;
use App\Models\OtpCode;
use App\Models\TrustedDevice;
use App\Models\User;
use App\Notifications\NewDeviceEmailCodeNotification;
use App\Notifications\OtpNotification;
use App\Notifications\SecurityAlertNotification;
use App\Services\Auth\DeviceFingerprintService;
use App\Services\Auth\OtpService;
use App\Services\Auth\Social\SocialIdentity;
use App\Services\Auth\Social\SocialTokenVerifier;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

final class DeviceCheckSocialVerifier implements SocialTokenVerifier
{
    public function verify(SocialProvider $provider, string $idToken): SocialIdentity
    {
        return new SocialIdentity($provider, 'sub-1', 'owner@example.qa', 'Owner');
    }
}

const TRUSTED_TEST_DEVICE_ID = 'known-device-0123456789';
const UNKNOWN_TEST_DEVICE_ID = 'new-device-0123456789ab';

beforeEach(function (): void {
    Cache::flush();
    Notification::fake();
    config(['qbazaar.auth.new_device_check.enabled' => true]);

    $this->user = User::factory()->create([
        'email' => 'owner@example.qa',
        'phone' => '+97455222333',
        'password' => Hash::make('Str0ng!Pass'),
        'phone_verified' => true,
        'email_verified' => true,
        'last_login_at' => Carbon::now()->subDay(),
    ]);

    TrustedDevice::query()->create([
        'user_id' => $this->user->id,
        'device_hash' => hash('sha256', 'device-id|' . TRUSTED_TEST_DEVICE_ID),
        'label' => 'ios',
        'last_ip' => '127.0.0.1',
        'last_used_at' => Carbon::now()->subDay(),
    ]);
});

function passwordLogin(string $deviceId): TestResponse
{
    return postJson('/api/v1/auth/login', [
        'identifier' => 'owner@example.qa',
        'password' => 'Str0ng!Pass',
    ], [DeviceFingerprintService::HEADER => $deviceId]);
}

function passwordLoginWith(string $password, string $deviceId): TestResponse
{
    return postJson('/api/v1/auth/login', [
        'identifier' => 'owner@example.qa',
        'password' => $password,
    ], [DeviceFingerprintService::HEADER => $deviceId]);
}

function smsCodeSentTo(User $user): string
{
    $code = null;

    Notification::assertSentTo($user, OtpNotification::class, function (OtpNotification $notification) use (&$code): bool {
        $code = $notification->code;

        return true;
    });

    return (string) $code;
}

it('lets a trusted device straight in', function (): void {
    passwordLogin(TRUSTED_TEST_DEVICE_ID)
        ->assertOk()
        ->assertJsonStructure(['data' => ['user', 'tokens' => ['access_token', 'refresh_token']]]);

    Notification::assertNothingSent();
});

it('holds a new device at an SMS challenge without issuing tokens', function (): void {
    $response = passwordLogin(UNKNOWN_TEST_DEVICE_ID)
        ->assertStatus(202)
        ->assertJsonPath('data.device_verification_required', true)
        ->assertJsonPath('data.sent_to', '+974*****333')
        ->assertJsonMissingPath('data.tokens');

    expect(strlen((string) $response->json('data.challenge_token')))->toBe(64)
        ->and(PersonalAccessToken::query()->count())->toBe(0)
        ->and(OtpCode::query()->where('recipient', '+97455222333')->sole()->purpose->value)->toBe('new_device');

    smsCodeSentTo($this->user);
});

it('issues tokens, trusts the device and alerts the user once the SMS code is right', function (): void {
    $token = passwordLogin(UNKNOWN_TEST_DEVICE_ID)->json('data.challenge_token');

    postJson('/api/v1/auth/device/verify', ['challenge_token' => $token, 'code' => smsCodeSentTo($this->user)])
        ->assertOk()
        ->assertJsonPath('data.user.id', $this->user->id)
        ->assertJsonPath('data.user.phone_verified', true)
        ->assertJsonStructure(['data' => ['tokens' => ['access_token', 'refresh_token']]]);

    expect(TrustedDevice::query()->where('user_id', $this->user->id)->count())->toBe(2);

    Notification::assertSentTo(
        $this->user,
        SecurityAlertNotification::class,
        fn (SecurityAlertNotification $n): bool => $n->toArray($this->user)['category'] === 'security.new_device',
    );

    passwordLogin(UNKNOWN_TEST_DEVICE_ID)->assertOk();
});

it('cannot reuse a challenge once it is completed', function (): void {
    $token = passwordLogin(UNKNOWN_TEST_DEVICE_ID)->json('data.challenge_token');
    $code = smsCodeSentTo($this->user);

    postJson('/api/v1/auth/device/verify', ['challenge_token' => $token, 'code' => $code])->assertOk();

    postJson('/api/v1/auth/device/verify', ['challenge_token' => $token, 'code' => $code])
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'AUTH_012');
});

it('rejects a wrong SMS code', function (): void {
    $token = passwordLogin(UNKNOWN_TEST_DEVICE_ID)->json('data.challenge_token');
    $wrong = smsCodeSentTo($this->user) === '000000' ? '111111' : '000000';

    postJson('/api/v1/auth/device/verify', ['challenge_token' => $token, 'code' => $wrong])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'AUTH_005');

    expect(PersonalAccessToken::query()->count())->toBe(0);
});

it('rejects an unknown challenge token', function (): void {
    postJson('/api/v1/auth/device/verify', ['challenge_token' => str_repeat('a', 64), 'code' => '123456'])
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'AUTH_012');
});

it('validates the verify payload', function (): void {
    postJson('/api/v1/auth/device/verify', ['challenge_token' => 'short', 'code' => 'abc'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['challenge_token', 'code'], 'error.details');
});

it('does not send a second SMS inside the cooldown', function (): void {
    passwordLogin(UNKNOWN_TEST_DEVICE_ID)->assertStatus(202);

    passwordLogin(UNKNOWN_TEST_DEVICE_ID)
        ->assertStatus(429)
        ->assertJsonPath('error.code', 'AUTH_006');
});

it('trusts the device an account was created on', function (): void {
    postJson('/api/v1/auth/register', [
        'full_name' => 'New Person',
        'email' => 'new@example.qa',
        'phone' => '+97455999000',
        'password' => 'Str0ng!Pass',
        'account_type' => 'private',
        'accepted_terms' => true,
    ], [DeviceFingerprintService::HEADER => UNKNOWN_TEST_DEVICE_ID])->assertCreated();

    postJson('/api/v1/auth/login', [
        'identifier' => 'new@example.qa',
        'password' => 'Str0ng!Pass',
    ], [DeviceFingerprintService::HEADER => UNKNOWN_TEST_DEVICE_ID])->assertOk();
});

it('skips the challenge when the check is turned off', function (): void {
    config(['qbazaar.auth.new_device_check.enabled' => false]);

    passwordLogin(UNKNOWN_TEST_DEVICE_ID)->assertOk();

    Notification::assertSentTo($this->user, SecurityAlertNotification::class);
});

it('burns the SMS code after too many wrong tries, so even the right code is then refused', function (): void {
    $this->withoutMiddleware(ThrottleRequests::class);
    $token = passwordLogin(UNKNOWN_TEST_DEVICE_ID)->json('data.challenge_token');
    $code = smsCodeSentTo($this->user);
    $wrong = $code === '000000' ? '111111' : '000000';

    foreach (range(1, OtpPurpose::NEW_DEVICE->maxAttempts()) as $attempt) {
        postJson('/api/v1/auth/device/verify', ['challenge_token' => $token, 'code' => $wrong])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'AUTH_005');
    }

    postJson('/api/v1/auth/device/verify', ['challenge_token' => $token, 'code' => $code])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'AUTH_005');

    expect(PersonalAccessToken::query()->count())->toBe(0);
});

it('refuses an SMS code that has expired, with the expired-code answer', function (): void {
    $token = passwordLogin(UNKNOWN_TEST_DEVICE_ID)->json('data.challenge_token');
    $code = smsCodeSentTo($this->user);

    OtpCode::query()->where('recipient', '+97455222333')->update(['expires_at' => Carbon::now()->subMinute()]);

    postJson('/api/v1/auth/device/verify', ['challenge_token' => $token, 'code' => $code])
        ->assertStatus(410)
        ->assertJsonPath('error.code', 'AUTH_004');

    expect(PersonalAccessToken::query()->count())->toBe(0);
});

it('replaces the earlier SMS code when the user signs in again after the wait', function (): void {
    $first = passwordLogin(UNKNOWN_TEST_DEVICE_ID)->json('data.challenge_token');
    $firstCode = smsCodeSentTo($this->user);

    $this->travel(2)->minutes();
    Notification::fake();
    $second = passwordLogin(UNKNOWN_TEST_DEVICE_ID)->json('data.challenge_token');
    $secondCode = smsCodeSentTo($this->user);

    postJson('/api/v1/auth/device/verify', ['challenge_token' => $first, 'code' => $firstCode])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'AUTH_005');

    postJson('/api/v1/auth/device/verify', ['challenge_token' => $second, 'code' => $secondCode])->assertOk();
});

function emailCodeSignIn(string $email, string $deviceId): TestResponse
{
    $code = app(OtpService::class)->issue($email, OtpPurpose::EMAIL_SIGN_IN)->rawCode;

    return postJson('/api/v1/auth/email-otp/verify', ['email' => $email, 'code' => $code], [DeviceFingerprintService::HEADER => $deviceId]);
}

it('holds an email-code sign-in from a new device at the SMS challenge', function (): void {
    $this->user->forceFill(['email_verified' => true])->save();

    emailCodeSignIn('owner@example.qa', UNKNOWN_TEST_DEVICE_ID)
        ->assertStatus(202)
        ->assertJsonPath('data.device_verification_required', true)
        ->assertJsonMissingPath('data.tokens');

    expect(PersonalAccessToken::query()->count())->toBe(0);
    smsCodeSentTo($this->user);

    emailCodeSignIn('owner@example.qa', TRUSTED_TEST_DEVICE_ID)->assertOk();
});

it('trusts the device of a brand-new account created by email code', function (): void {
    $email = 'fresh@example.qa';
    $code = app(OtpService::class)->issue($email, OtpPurpose::EMAIL_SIGN_IN)->rawCode;

    postJson('/api/v1/auth/email-otp/verify', [
        'email' => $email,
        'code' => $code,
        'full_name' => 'Fresh Person',
        'phone' => '+97455888777',
        'account_type' => 'private',
        'accepted_terms' => true,
    ], [DeviceFingerprintService::HEADER => UNKNOWN_TEST_DEVICE_ID])->assertCreated();

    emailCodeSignIn($email, UNKNOWN_TEST_DEVICE_ID)->assertOk();
    Notification::assertNotSentTo(User::query()->where('email', $email)->sole(), OtpNotification::class);
});

it('does not send the SMS to a phone that may belong to whoever pre-registered the email', function (): void {
    $victim = User::factory()->create([
        'email' => 'victim@example.qa',
        'email_verified' => false,
        'phone' => '+97455000111',
        'phone_verified' => false,
    ]);

    emailCodeSignIn('victim@example.qa', UNKNOWN_TEST_DEVICE_ID)
        ->assertOk()
        ->assertJsonStructure(['data' => ['tokens' => ['access_token']]]);

    Notification::assertNotSentTo($victim, OtpNotification::class);
    expect(TrustedDevice::query()->where('user_id', $victim->id)->count())->toBe(1);
});

it('holds a Google or Apple sign-in from a new device at the SMS challenge', function (): void {
    app()->instance(SocialTokenVerifier::class, new DeviceCheckSocialVerifier);

    $this->user->forceFill(['email_verified' => true])->save();

    postJson('/api/v1/auth/social/google', ['id_token' => 'good-token'], [DeviceFingerprintService::HEADER => UNKNOWN_TEST_DEVICE_ID])
        ->assertStatus(202)
        ->assertJsonPath('data.device_verification_required', true)
        ->assertJsonMissingPath('data.tokens');

    postJson('/api/v1/auth/social/google', ['id_token' => 'good-token'], [DeviceFingerprintService::HEADER => TRUSTED_TEST_DEVICE_ID])
        ->assertOk();
});

it('texts a fresh code on resend, keeps the token and kills the earlier code', function (): void {
    $token = passwordLogin(UNKNOWN_TEST_DEVICE_ID)->json('data.challenge_token');
    $firstCode = smsCodeSentTo($this->user);

    postJson('/api/v1/auth/device/resend', ['challenge_token' => $token])
        ->assertStatus(429)
        ->assertJsonPath('error.code', 'AUTH_006');

    $this->travel(2)->minutes();
    Notification::fake();

    postJson('/api/v1/auth/device/resend', ['challenge_token' => $token])
        ->assertStatus(202)
        ->assertJsonPath('data.challenge_token', $token)
        ->assertJsonPath('data.can_resend_in', 60);

    $secondCode = smsCodeSentTo($this->user);

    postJson('/api/v1/auth/device/verify', ['challenge_token' => $token, 'code' => $firstCode === $secondCode ? '000000' : $firstCode])
        ->assertStatus(422);
    postJson('/api/v1/auth/device/verify', ['challenge_token' => $token, 'code' => $secondCode])->assertOk();
});

it('refuses to resend for an unknown or finished challenge', function (): void {
    postJson('/api/v1/auth/device/resend', ['challenge_token' => str_repeat('b', 64)])
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'AUTH_012');

    postJson('/api/v1/auth/device/resend', ['challenge_token' => 'short'])->assertStatus(422);
});

it('asks again once a trusted device has been idle past the trust window', function (): void {
    config(['qbazaar.auth.new_device_check.trusted_device_days' => 180]);
    TrustedDevice::query()->where('user_id', $this->user->id)->update(['last_used_at' => Carbon::now()->subDays(181)]);

    passwordLogin(TRUSTED_TEST_DEVICE_ID)->assertStatus(202);
});

it('keeps a trusted device trusted while it keeps signing in', function (): void {
    TrustedDevice::query()->where('user_id', $this->user->id)->update(['last_used_at' => Carbon::now()->subDays(100)]);

    passwordLogin(TRUSTED_TEST_DEVICE_ID)->assertOk();

    $trusted = TrustedDevice::query()->where('user_id', $this->user->id)->firstOrFail();

    expect($trusted->last_used_at->gt(Carbon::now()->subMinute()))->toBeTrue();
});

it('forgets a device when its session is ended from the sessions list', function (): void {
    $token = passwordLogin(UNKNOWN_TEST_DEVICE_ID)->json('data.challenge_token');
    $verified = postJson('/api/v1/auth/device/verify', ['challenge_token' => $token, 'code' => smsCodeSentTo($this->user)])->assertOk();
    $access = (string) $verified->json('data.tokens.access_token');
    $sessionId = PersonalAccessToken::findToken($access)->getKey();

    passwordLogin(UNKNOWN_TEST_DEVICE_ID)->assertOk();

    deleteJson("/api/v1/account/sessions/{$sessionId}", [], ['Authorization' => 'Bearer ' . $access])->assertNoContent();

    $this->travel(2)->minutes();
    Notification::fake();
    passwordLogin(UNKNOWN_TEST_DEVICE_ID)->assertStatus(202);
});

it('queues the new-device alert for mail and the in-app inbox', function (): void {
    $alert = new SecurityAlertNotification('ios / Safari', '203.0.113.9', Carbon::now());

    expect($alert)->toBeInstanceOf(ShouldQueue::class)
        ->and($alert->via($this->user))->toBe(['mail', 'database'])
        ->and($alert->toArray($this->user)['category'])->toBe('security.new_device');
});

it('leaves the admin panel sign-in alone while the check is on', function (): void {
    $this->withoutVite();
    config(['scout.driver' => null]);
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->user->assignRole('moderator');

    $this->post('/admin/login', ['email' => 'owner@example.qa', 'password' => 'Str0ng!Pass'])
        ->assertRedirect(route('admin.dashboard'));

    Notification::assertNotSentTo($this->user, OtpNotification::class);
});

function emailCodeSentTo(User $user): string
{
    $code = null;

    Notification::assertSentTo($user, NewDeviceEmailCodeNotification::class, function (NewDeviceEmailCodeNotification $notification) use (&$code): bool {
        $code = $notification->code;

        return true;
    });

    return (string) $code;
}

it('sends the code by SMS by default and shows only masked destinations', function (): void {
    $response = passwordLogin(UNKNOWN_TEST_DEVICE_ID)
        ->assertStatus(202)
        ->assertJsonPath('data.channel', 'sms')
        ->assertJsonPath('data.sent_to', '+974*****333')
        ->assertJsonPath('data.available_channels.0', ['channel' => 'sms', 'destination' => '+974*****333'])
        ->assertJsonPath('data.available_channels.1', ['channel' => 'email', 'destination' => 'o***@example.qa']);

    expect($response->getContent())->not->toContain('+97455222333')->not->toContain('owner@example.qa');
    Notification::assertNotSentTo($this->user, NewDeviceEmailCodeNotification::class);
});

it('falls back to email when the phone is not verified, and never texts an unverified phone', function (): void {
    $this->user->forceFill(['phone_verified' => false])->save();

    $token = passwordLogin(UNKNOWN_TEST_DEVICE_ID)
        ->assertStatus(202)
        ->assertJsonPath('data.channel', 'email')
        ->assertJsonPath('data.sent_to', 'o***@example.qa')
        ->assertJsonCount(1, 'data.available_channels')
        ->json('data.challenge_token');

    Notification::assertNotSentTo($this->user, OtpNotification::class);

    postJson('/api/v1/auth/device/verify', ['challenge_token' => $token, 'code' => emailCodeSentTo($this->user)])
        ->assertOk()
        ->assertJsonStructure(['data' => ['tokens' => ['access_token']]]);
});

it('refuses to let an account with no verified phone or email in unchallenged', function (): void {
    $this->user->forceFill(['phone_verified' => false, 'email_verified' => false])->save();

    passwordLogin(UNKNOWN_TEST_DEVICE_ID)
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'AUTH_018');

    expect(PersonalAccessToken::query()->count())->toBe(0);
    Notification::assertNothingSent();
});

it('switches the code to email, kills the SMS code and shares the cooldown', function (): void {
    $token = passwordLogin(UNKNOWN_TEST_DEVICE_ID)->json('data.challenge_token');
    $smsCode = smsCodeSentTo($this->user);

    postJson('/api/v1/auth/device/resend', ['challenge_token' => $token, 'channel' => 'email'])
        ->assertStatus(429)
        ->assertJsonPath('error.code', 'AUTH_006');

    $this->travel(2)->minutes();
    Notification::fake();

    postJson('/api/v1/auth/device/resend', ['challenge_token' => $token, 'channel' => 'email'])
        ->assertStatus(202)
        ->assertJsonPath('data.channel', 'email')
        ->assertJsonPath('data.challenge_token', $token);

    $emailCode = emailCodeSentTo($this->user);

    postJson('/api/v1/auth/device/verify', ['challenge_token' => $token, 'code' => $smsCode === $emailCode ? '000000' : $smsCode])
        ->assertStatus(422);
    postJson('/api/v1/auth/device/verify', ['challenge_token' => $token, 'code' => $emailCode])->assertOk();
});

it('counts SMS and email sends together against the hourly ceiling', function (): void {
    config(['qbazaar.otp.max_per_hour' => 2]);
    $token = passwordLogin(UNKNOWN_TEST_DEVICE_ID)->json('data.challenge_token');

    $this->travel(2)->minutes();
    postJson('/api/v1/auth/device/resend', ['challenge_token' => $token, 'channel' => 'email'])->assertStatus(202);

    $this->travel(2)->minutes();
    postJson('/api/v1/auth/device/resend', ['challenge_token' => $token, 'channel' => 'sms'])
        ->assertStatus(429)
        ->assertJsonPath('error.code', 'AUTH_006');
});

it('refuses a channel the account cannot use', function (): void {
    $this->user->forceFill(['email_verified' => false])->save();
    $token = passwordLogin(UNKNOWN_TEST_DEVICE_ID)->json('data.challenge_token');

    $this->travel(2)->minutes();

    postJson('/api/v1/auth/device/resend', ['challenge_token' => $token, 'channel' => 'email'])->assertStatus(422);
    postJson('/api/v1/auth/device/resend', ['challenge_token' => $token, 'channel' => 'fax'])->assertStatus(422);
});

it('never trusts the server-side fallback fingerprint, even when a matching row exists', function (): void {
    config(['qbazaar.auth.new_device_check.enabled' => false]);
    $noHeader = fn (): TestResponse => postJson('/api/v1/auth/login', ['identifier' => 'owner@example.qa', 'password' => 'Str0ng!Pass']);

    $noHeader()->assertOk();
    expect(TrustedDevice::query()->where('user_id', $this->user->id)->count())->toBe(2);

    config(['qbazaar.auth.new_device_check.enabled' => true]);

    $noHeader()->assertStatus(202);
});

it('drops the pre-registrant\'s verified phone when the email owner takes the account over', function (): void {
    $this->user->forceFill(['email_verified' => false, 'phone_verified' => true])->save();

    emailCodeSignIn('owner@example.qa', UNKNOWN_TEST_DEVICE_ID)
        ->assertOk()
        ->assertJsonStructure(['data' => ['tokens' => ['access_token']]]);

    Notification::assertNotSentTo($this->user, OtpNotification::class);
    expect($this->user->refresh()->phone_verified)->toBeFalse()
        ->and($this->user->email_verified)->toBeTrue();
});

it('keeps the old code alive when a switch to the other channel cannot be sent', function (): void {
    $token = passwordLogin(UNKNOWN_TEST_DEVICE_ID)->json('data.challenge_token');
    $smsCode = smsCodeSentTo($this->user);

    $this->travel(2)->minutes();
    config(['mail.default' => 'log']);
    app()->instance('env', 'production');

    postJson('/api/v1/auth/device/resend', ['challenge_token' => $token, 'channel' => 'email'])
        ->assertStatus(503)
        ->assertJsonPath('error.code', 'AUTH_017');

    postJson('/api/v1/auth/device/verify', ['challenge_token' => $token, 'code' => $smsCode])->assertOk();
});

it('does not store a trusted-device row for a client without a device id', function (): void {
    $token = postJson('/api/v1/auth/login', ['identifier' => 'owner@example.qa', 'password' => 'Str0ng!Pass'])
        ->assertStatus(202)
        ->json('data.challenge_token');

    postJson('/api/v1/auth/device/verify', ['challenge_token' => $token, 'code' => smsCodeSentTo($this->user)])->assertOk();

    expect(TrustedDevice::query()->where('user_id', $this->user->id)->count())->toBe(1);
});

it('forgets every trusted device when the password is reset', function (): void {
    $token = Password::broker()->createToken($this->user);

    app(ResetPasswordAction::class)->execute('owner@example.qa', $token, 'N3w!Passw0rd');

    expect(TrustedDevice::query()->where('user_id', $this->user->id)->count())->toBe(0);
    passwordLoginWith('N3w!Passw0rd', TRUSTED_TEST_DEVICE_ID)->assertStatus(202);
});

it('forgets every trusted device when the account is deactivated', function (): void {
    app(DeactivateAccountAction::class)->execute($this->user);

    expect(TrustedDevice::query()->where('user_id', $this->user->id)->count())->toBe(0);
});

it('treats a device whose trust lapsed as new for the sign-in alert', function (): void {
    TrustedDevice::query()->where('user_id', $this->user->id)->update(['last_used_at' => Carbon::now()->subDays(200)]);

    $token = passwordLogin(TRUSTED_TEST_DEVICE_ID)->json('data.challenge_token');
    postJson('/api/v1/auth/device/verify', ['challenge_token' => $token, 'code' => smsCodeSentTo($this->user)])->assertOk();

    Notification::assertSentTo($this->user, SecurityAlertNotification::class);
});

it('forgets the device of a session even after the refresh token rotated with another fingerprint', function (): void {
    $token = passwordLogin(UNKNOWN_TEST_DEVICE_ID)->json('data.challenge_token');
    $verified = postJson('/api/v1/auth/device/verify', ['challenge_token' => $token, 'code' => smsCodeSentTo($this->user)])->assertOk();

    $refreshed = postJson('/api/v1/auth/refresh', ['refresh_token' => $verified->json('data.tokens.refresh_token')])->assertOk();
    $access = (string) $refreshed->json('data.tokens.access_token');
    $sessionId = PersonalAccessToken::findToken($access)->getKey();

    deleteJson("/api/v1/account/sessions/{$sessionId}", [], ['Authorization' => 'Bearer ' . $access])->assertNoContent();

    $hash = hash('sha256', 'device-id|' . UNKNOWN_TEST_DEVICE_ID);
    expect(TrustedDevice::query()->where('user_id', $this->user->id)->where('device_hash', $hash)->exists())->toBeFalse();
});

it('does not let a resend revive a challenge that was just completed', function (): void {
    $token = passwordLogin(UNKNOWN_TEST_DEVICE_ID)->json('data.challenge_token');
    postJson('/api/v1/auth/device/verify', ['challenge_token' => $token, 'code' => smsCodeSentTo($this->user)])->assertOk();
    $this->travel(2)->minutes();

    postJson('/api/v1/auth/device/resend', ['challenge_token' => $token])
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'AUTH_012');
});

it('answers 409 while another request holds the same challenge', function (): void {
    $token = passwordLogin(UNKNOWN_TEST_DEVICE_ID)->json('data.challenge_token');
    $lock = Cache::lock('auth:device-challenge-lock:' . hash('sha256', $token), 30);
    expect($lock->get())->toBeTrue();

    postJson('/api/v1/auth/device/resend', ['challenge_token' => $token])->assertStatus(409);

    $lock->release();
});

it('gives every challenge its own resend and verify buckets', function (): void {
    $first = str_repeat('a', 64);
    $second = str_repeat('b', 64);

    foreach (range(1, 3) as $attempt) {
        postJson('/api/v1/auth/device/resend', ['challenge_token' => $first])->assertStatus(401);
    }
    expect(postJson('/api/v1/auth/device/resend', ['challenge_token' => $first])->getStatusCode())->toBe(429)
        ->and(postJson('/api/v1/auth/device/resend', ['challenge_token' => $second])->getStatusCode())->toBe(401);

    foreach (range(1, 5) as $attempt) {
        postJson('/api/v1/auth/device/verify', ['challenge_token' => $first, 'code' => '000000'])->assertStatus(401);
    }
    expect(postJson('/api/v1/auth/device/verify', ['challenge_token' => $first, 'code' => '000000'])->getStatusCode())->toBe(429)
        ->and(postJson('/api/v1/auth/device/verify', ['challenge_token' => $second, 'code' => '000000'])->getStatusCode())->toBe(401);
});

it('lets garbage resends from one address leave a real challenge able to resend', function (): void {
    $real = passwordLogin(UNKNOWN_TEST_DEVICE_ID)->json('data.challenge_token');

    foreach (range(1, 12) as $i) {
        postJson('/api/v1/auth/device/resend', ['challenge_token' => str_pad((string) $i, 64, 'x')])->assertStatus(401);
    }

    $this->travel(2)->minutes();

    postJson('/api/v1/auth/device/resend', ['challenge_token' => $real])->assertStatus(202);
});
