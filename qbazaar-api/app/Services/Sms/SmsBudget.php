<?php

declare(strict_types=1);

namespace App\Services\Sms;

use App\Enums\PlatformSetting;
use App\Enums\SmsPurpose;
use App\Enums\UserStatus;
use App\Models\User;
use App\Notifications\Admin\SmsBudgetReachedNotification;
use App\Services\Admin\StaffDirectory;
use App\Services\Settings\SettingsService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

/**
 * The platform-wide brake on provider sends. Every limit elsewhere is per
 * recipient, IP or account; this counts all of them together per day, so a
 * spread-out burst still stops at a known ceiling. Admin test messages are
 * exempt so staff can still check the provider while sending is paused.
 */
class SmsBudget
{
    public const string ALERT_PERMISSION = 'integrations.manage';

    public function __construct(
        private readonly SettingsService $settings,
        private readonly StaffDirectory $staff,
    ) {}

    /**
     * Counts one send and refuses it when sending is paused or the day's
     * budget is spent.
     *
     * @throws SmsSendException not retryable: a later retry would hit the same wall
     */
    public function claim(SmsPurpose $purpose): void
    {
        if ($purpose === SmsPurpose::TEST) {
            return;
        }

        if ($this->settings->enabled(PlatformSetting::SMS_PAUSED)) {
            throw new SmsSendException('sms_paused', 'SMS sending is paused.');
        }

        $budget = $this->settings->integer(PlatformSetting::SMS_DAILY_BUDGET);

        if ($budget > 0 && $this->countToday() > $budget) {
            $this->alertOncePerDay($budget);

            throw new SmsSendException('sms_budget_reached', 'The daily SMS budget is used up.');
        }
    }

    private function countToday(): int
    {
        $key = $this->counterKey();

        Cache::add($key, 0, now()->addDays(2));

        return (int) Cache::increment($key);
    }

    private function alertOncePerDay(int $budget): void
    {
        if (! Cache::add('sms:budget:alerted:' . now()->format('Ymd'), true, now()->addDays(2))) {
            return;
        }

        $ids = $this->staff->idsWithPermission(self::ALERT_PERMISSION);

        if ($ids === []) {
            return;
        }

        $recipients = User::query()->whereIn('id', $ids)->where('status', UserStatus::ACTIVE->value)->get();

        Notification::send($recipients, new SmsBudgetReachedNotification($budget));
    }

    private function counterKey(): string
    {
        return 'sms:budget:count:' . now()->format('Ymd');
    }
}
