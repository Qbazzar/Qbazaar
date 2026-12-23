<?php

declare(strict_types=1);

namespace App\Services\Sms;

use App\Enums\PlatformSetting;
use App\Enums\SmsPurpose;
use App\Enums\UserStatus;
use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Models\User;
use App\Notifications\Admin\SmsBudgetReachedNotification;
use App\Services\Admin\StaffDirectory;
use App\Services\Settings\SettingsService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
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

    /** How long an empty recipient list is remembered, so a storm of blocked sends asks once. */
    private const int NO_RECIPIENTS_SECONDS = 60;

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

    /**
     * Whether a send would go through right now. Read-only (no count is
     * taken), so a caller can refuse a request before it spends a cooldown
     * or a daily slot on a message that would never leave.
     */
    public function isOpen(): bool
    {
        if ($this->settings->enabled(PlatformSetting::SMS_PAUSED)) {
            return false;
        }

        $budget = $this->settings->integer(PlatformSetting::SMS_DAILY_BUDGET);

        return $budget <= 0 || (int) Cache::get($this->counterKey(), 0) < $budget;
    }

    /**
     * @throws DomainException AUTH_017 (503) when sending is paused or the day's budget is spent
     */
    public function ensureOpen(): void
    {
        if (! $this->isOpen()) {
            throw new DomainException(ErrorCode::AUTH_DEVICE_SMS_UNAVAILABLE);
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
        $alertKey = 'sms:budget:alerted:' . self::day();

        if (Cache::has($alertKey) || Cache::has($this->noRecipientsKey())) {
            return;
        }

        $ids = $this->staff->idsWithPermission(self::ALERT_PERMISSION);
        $recipients = $ids === [] ? collect() : User::query()->whereIn('id', $ids)->where('status', UserStatus::ACTIVE->value)->get();

        // Claimed only once someone can be told, so an empty staff list does not hide the next try.
        if ($recipients->isEmpty()) {
            Cache::put($this->noRecipientsKey(), true, self::NO_RECIPIENTS_SECONDS);
            Log::warning('sms.budget_reached_nobody_to_alert');

            return;
        }

        if (! Cache::add($alertKey, true, now()->addDays(2))) {
            return;
        }

        Notification::send($recipients, new SmsBudgetReachedNotification($budget));
    }

    /**
     * The budget day follows Qatar time, so it resets at local midnight.
     */
    public static function day(): string
    {
        return now('Asia/Qatar')->format('Ymd');
    }

    private function noRecipientsKey(): string
    {
        return 'sms:budget:no-recipients';
    }

    private function counterKey(): string
    {
        return 'sms:budget:count:' . self::day();
    }
}
