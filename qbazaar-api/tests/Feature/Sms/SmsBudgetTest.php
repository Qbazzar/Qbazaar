<?php

declare(strict_types=1);

use App\Enums\PlatformSetting;
use App\Enums\SmsPurpose;
use App\Enums\SmsStatus;
use App\Models\OtpCode;
use App\Models\SmsMessage;
use App\Models\User;
use App\Notifications\Admin\SmsBudgetReachedNotification;
use App\Services\Admin\StaffDirectory;
use App\Services\Settings\SettingsService;
use App\Services\Sms\OutboundSms;
use App\Services\Sms\SmsBudget;
use App\Services\Sms\SmsSender;
use App\Services\Sms\SmsSendException;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Cache::flush();
    Notification::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
});

function sendSms(SmsPurpose $purpose = SmsPurpose::OTP): void
{
    app(SmsSender::class)->send('+97455123456', new OutboundSms(body: 'Your code is 123456', purpose: $purpose));
}

it('lets sends through while the budget has room', function (): void {
    config(['qbazaar.sms.daily_budget' => 2]);

    sendSms();
    sendSms();

    expect(SmsMessage::query()->where('status', SmsStatus::FAILED->value)->count())->toBe(0);
});

it('refuses sends past the budget, records them and alerts staff once a day', function (): void {
    config(['qbazaar.sms.daily_budget' => 1]);
    $admin = User::factory()->create()->assignRole('super_admin');

    sendSms();

    expect(fn () => sendSms())->toThrow(SmsSendException::class);
    expect(fn () => sendSms())->toThrow(SmsSendException::class);

    expect(SmsMessage::query()->where('error_code', 'sms_budget_reached')->count())->toBe(2);
    Notification::assertSentToTimes($admin, SmsBudgetReachedNotification::class, 1);
});

it('starts a fresh budget the next day', function (): void {
    config(['qbazaar.sms.daily_budget' => 1]);

    sendSms();
    $this->travel(1)->day();

    sendSms();

    expect(SmsMessage::query()->where('status', SmsStatus::FAILED->value)->count())->toBe(0);
});

it('lets the admin setting override the config budget', function (): void {
    config(['qbazaar.sms.daily_budget' => 1]);
    $admin = User::factory()->create()->assignRole('super_admin');
    app(SettingsService::class)->put(PlatformSetting::SMS_DAILY_BUDGET, 5, $admin);

    sendSms();
    sendSms();

    expect(SmsMessage::query()->where('status', SmsStatus::FAILED->value)->count())->toBe(0);
});

it('stops everything but admin tests while paused', function (): void {
    config(['qbazaar.sms.paused' => true]);

    expect(fn () => sendSms())->toThrow(SmsSendException::class);

    sendSms(SmsPurpose::TEST);

    expect(SmsMessage::query()->where('error_code', 'sms_paused')->count())->toBe(1);
});

it('treats a budget of 0 as no limit', function (): void {
    config(['qbazaar.sms.daily_budget' => 0]);

    sendSms();
    sendSms();

    expect(SmsMessage::query()->where('status', SmsStatus::FAILED->value)->count())->toBe(0);
});

it('answers 503 before spending a code, a cooldown or a daily slot when sending is blocked', function (): void {
    config(['qbazaar.sms.paused' => true]);

    postJson('/api/v1/auth/send-otp', ['phone' => '+97455123456'])
        ->assertStatus(503)
        ->assertJsonPath('error.code', 'AUTH_017');

    expect(OtpCode::query()->count())->toBe(0)
        ->and(Cache::get('otp:day:recipient:' . SmsBudget::day() . ':' . sha1('+97455123456')))->toBeNull();

    config(['qbazaar.sms.paused' => false]);

    postJson('/api/v1/auth/send-otp', ['phone' => '+97455123456'])->assertStatus(202);
});

it('answers 503 on resend too once the budget is spent', function (): void {
    config(['qbazaar.sms.daily_budget' => 1]);
    Cache::put('sms:budget:count:' . SmsBudget::day(), 1, now()->addDay());

    postJson('/api/v1/auth/resend-otp', ['phone' => '+97455123456'])->assertStatus(503);
});

it('does not move the counter while checking', function (): void {
    config(['qbazaar.sms.daily_budget' => 5]);

    app(SmsBudget::class)->ensureOpen();

    expect(Cache::get('sms:budget:count:' . SmsBudget::day()))->toBeNull();
});

it('looks for alert recipients once while nobody can be alerted', function (): void {
    config(['qbazaar.sms.daily_budget' => 1]);
    User::query()->delete();
    $directory = new class extends StaffDirectory
    {
        public int $lookups = 0;

        public function idsWithPermission(string $permission): array
        {
            $this->lookups++;

            return parent::idsWithPermission($permission);
        }
    };
    app()->instance(StaffDirectory::class, $directory);

    sendSms();

    foreach (range(1, 3) as $ignored) {
        expect(fn () => sendSms())->toThrow(SmsSendException::class);
    }

    expect($directory->lookups)->toBe(1);

    Cache::forget('sms:budget:no-recipients');
    expect(fn () => sendSms())->toThrow(SmsSendException::class);

    expect($directory->lookups)->toBe(2);
});
