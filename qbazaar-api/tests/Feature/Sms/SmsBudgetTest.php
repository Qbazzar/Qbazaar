<?php

declare(strict_types=1);

use App\Enums\PlatformSetting;
use App\Enums\SmsPurpose;
use App\Enums\SmsStatus;
use App\Models\SmsMessage;
use App\Models\User;
use App\Notifications\Admin\SmsBudgetReachedNotification;
use App\Services\Settings\SettingsService;
use App\Services\Sms\OutboundSms;
use App\Services\Sms\SmsSender;
use App\Services\Sms\SmsSendException;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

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
