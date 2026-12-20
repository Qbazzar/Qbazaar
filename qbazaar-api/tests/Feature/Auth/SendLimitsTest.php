<?php

declare(strict_types=1);

use App\Enums\OtpPurpose;
use App\Enums\SupportTicketCategory;
use App\Exceptions\DomainException;
use App\Models\User;
use App\Services\Auth\DeviceFingerprintService;
use App\Services\Auth\ThrottledOtpIssuer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Cache::flush();
    Notification::fake();
});

describe('code send routes', function (): void {
    it('keeps the per-minute bucket on the phone whatever extra fields are sent', function (): void {
        $first = postJson('/api/v1/auth/send-otp', ['phone' => '+97455123456', 'email' => 'a@example.qa']);
        $second = postJson('/api/v1/auth/send-otp', ['phone' => '+97455123456', 'email' => 'b@example.qa']);

        expect((int) $second->headers->get('X-RateLimit-Remaining'))
            ->toBe((int) $first->headers->get('X-RateLimit-Remaining') - 1);
    });

    it('keeps the email routes on the email whatever phone is sent', function (): void {
        config(['qbazaar.otp.max_per_minute' => 1]);

        postJson('/api/v1/auth/email-otp/send', ['email' => 'one@example.qa', 'phone' => '+97455000001'])->assertStatus(202);
        postJson('/api/v1/auth/email-otp/send', ['email' => 'one@example.qa', 'phone' => '+97455000002'])->assertStatus(429);
    });
});

describe('daily ceiling inside the issuer', function (): void {
    it('stops a recipient at the daily ceiling on any route', function (): void {
        config(['qbazaar.otp.max_per_hour' => 100, 'qbazaar.otp.max_per_day_per_phone' => 2]);
        $issuer = app(ThrottledOtpIssuer::class);

        $issuer->issue('+97455123456', OtpPurpose::PHONE_CHANGE);
        $this->travel(61)->seconds();
        $issuer->issue('+97455123456', OtpPurpose::PHONE_CHANGE);
        $this->travel(61)->seconds();

        expect(fn () => $issuer->issue('+97455123456', OtpPurpose::PHONE_CHANGE))->toThrow(DomainException::class);

        $this->travel(1)->day();
        $issuer->issue('+97455123456', OtpPurpose::PHONE_CHANGE);
    });

    it('gives a code back when the send fails', function (): void {
        config(['qbazaar.otp.max_per_hour' => 100, 'qbazaar.otp.max_per_day_per_phone' => 1]);
        $issuer = app(ThrottledOtpIssuer::class);

        $issuer->issue('+97455123456', OtpPurpose::PHONE_VERIFICATION);
        $issuer->release('+97455123456', OtpPurpose::PHONE_VERIFICATION);

        expect($issuer->issue('+97455123456', OtpPurpose::PHONE_VERIFICATION)->rawCode)->not->toBe('');
    });

    it('caps the codes one account is sent in a day across its phone and email', function (): void {
        config(['qbazaar.otp.max_per_hour' => 100, 'qbazaar.otp.max_device_codes_per_day' => 2]);
        $issuer = app(ThrottledOtpIssuer::class);

        $issuer->issue('+97455123456', OtpPurpose::NEW_DEVICE, 'user-1');
        $this->travel(61)->seconds();
        $issuer->issue('owner@example.qa', OtpPurpose::NEW_DEVICE, 'user-1');
        $this->travel(61)->seconds();

        expect(fn () => $issuer->issue('+97455123456', OtpPurpose::NEW_DEVICE, 'user-1'))->toThrow(DomainException::class);
    });
});

describe('phone change', function (): void {
    it('has a daily ceiling per target number', function (): void {
        config(['qbazaar.otp.max_per_day_per_phone' => 1]);
        $user = User::factory()->create(['password' => Hash::make('Str0ng!Pass')]);
        Sanctum::actingAs($user);

        $payload = ['phone' => '+97455999888', 'reauth_code' => '000000'];

        postJson('/api/v1/account/phone', $payload);
        postJson('/api/v1/account/phone', $payload)->assertStatus(429);
    });
});

describe('phone change per IP', function (): void {
    it('has a daily ceiling per IP whatever numbers are tried', function (): void {
        config(['qbazaar.otp.max_per_day_per_ip' => 1]);
        Sanctum::actingAs(User::factory()->create());

        postJson('/api/v1/account/phone', ['phone' => '+97455999881', 'reauth_code' => '000000']);
        postJson('/api/v1/account/phone', ['phone' => '+97455999882', 'reauth_code' => '000000'])->assertStatus(429);
    });
});

describe('device challenge resends', function (): void {
    it('stops resending after the per-challenge cap', function (): void {
        config([
            'qbazaar.auth.new_device_check.enabled' => true,
            'qbazaar.otp.max_per_hour' => 100,
            'qbazaar.otp.max_device_resends' => 1,
        ]);
        User::factory()->create([
            'email' => 'owner@example.qa',
            'phone' => '+97455222333',
            'password' => Hash::make('Str0ng!Pass'),
            'phone_verified' => true,
            'email_verified' => true,
            'last_login_at' => Carbon::now()->subDay(),
        ]);

        $token = postJson('/api/v1/auth/login', ['identifier' => 'owner@example.qa', 'password' => 'Str0ng!Pass'], [DeviceFingerprintService::HEADER => 'new-device-0123456789ab'])
            ->assertStatus(202)
            ->json('data.challenge_token');

        $this->travel(2)->minutes();
        postJson('/api/v1/auth/device/resend', ['challenge_token' => $token])->assertStatus(202);

        $this->travel(2)->minutes();
        postJson('/api/v1/auth/device/resend', ['challenge_token' => $token])
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'AUTH_006');
    });
});

describe('support tickets and reports', function (): void {
    it('limits signed-in tickets per user per day', function (): void {
        config(['qbazaar.support.tickets_per_day_per_user' => 2]);
        Sanctum::actingAs(User::factory()->create());
        $payload = ['subject' => 'Hello there', 'category' => SupportTicketCategory::cases()[0]->value, 'body' => 'A long enough question body.'];

        postJson('/api/v1/support/tickets', $payload)->assertStatus(201);
        postJson('/api/v1/support/tickets', $payload)->assertStatus(201);
        postJson('/api/v1/support/tickets', $payload)->assertStatus(429);
    });

    it('limits reports per user per day', function (): void {
        config(['qbazaar.reports.max_per_user_per_day' => 2]);
        Sanctum::actingAs(User::factory()->create());

        postJson('/api/v1/reports', []);
        postJson('/api/v1/reports', []);
        postJson('/api/v1/reports', [])->assertStatus(429);
    });

    it('limits guest tickets per IP per hour', function (): void {
        config(['qbazaar.support.tickets_per_hour_per_ip' => 2]);
        $payload = ['subject' => 'Hello there', 'category' => SupportTicketCategory::cases()[0]->value, 'body' => 'A long enough question body.', 'email' => 'guest@example.qa'];

        postJson('/api/v1/support/tickets', $payload)->assertStatus(201);
        postJson('/api/v1/support/tickets', $payload)->assertStatus(201);
        postJson('/api/v1/support/tickets', $payload)->assertStatus(429);
    });
});
