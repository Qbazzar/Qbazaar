<?php

declare(strict_types=1);

namespace App\Services\Health;

use App\Enums\UserStatus;
use App\Jobs\Health\AlertWebAppThrottledJob;
use App\Models\User;
use App\Notifications\Admin\WebAppThrottledNotification;
use App\Services\Admin\StaffDirectory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

/**
 * A 429 on the web server's own bucket makes the site render real pages as
 * 404, so staff must hear about it. Rejections arrive in spikes: each one
 * only bumps a cache counter, and the first of a window queues the alert.
 */
class WebAppThrottleAlert
{
    /** Reserved for super_admin (see PermissionMatrix). */
    public const string ALERT_PERMISSION = 'integrations.manage';

    public const string COUNTER_KEY = 'api:web-app-throttled';

    public const int WINDOW_SECONDS = 600;

    private const string MAIL_COOLDOWN_KEY = 'api:web-app-throttled:mailed';

    /** A flood must not eat the mail quota that sign-in codes and password resets share. */
    private const int MAIL_COOLDOWN_SECONDS = 21600;

    /** Lets the count build up before anyone reads it. */
    private const int REPORT_DELAY_SECONDS = 60;

    public function __construct(private readonly StaffDirectory $staff) {}

    public function recordRejection(int $limit): void
    {
        // The visitor must still get the plain 429 when the cache or queue fails.
        rescue(function () use ($limit): void {
            if (RateLimiter::hit(self::COUNTER_KEY, self::WINDOW_SECONDS) !== 1) {
                return;
            }

            Log::warning('api.web_app_throttled', ['limit_per_minute' => $limit, 'window_seconds' => self::WINDOW_SECONDS]);
            AlertWebAppThrottledJob::dispatch($limit, now()->toIso8601String())->delay(self::REPORT_DELAY_SECONDS);
        });
    }

    public function notifyStaff(int $limit, string $since): void
    {
        // A backed-up queue can outlive the counter; the alert still means at least one.
        $rejected = max(1, (int) RateLimiter::attempts(self::COUNTER_KEY));
        $recipients = User::query()
            ->whereIn('id', $this->staff->idsWithPermission(self::ALERT_PERMISSION))
            ->where('status', UserStatus::ACTIVE->value)
            ->get();

        if ($recipients->isEmpty()) {
            Log::warning('api.web_app_throttled_nobody_to_alert', ['rejected' => $rejected]);

            return;
        }

        $withMail = Cache::add(self::MAIL_COOLDOWN_KEY, true, now()->addSeconds(self::MAIL_COOLDOWN_SECONDS));

        Notification::send($recipients, new WebAppThrottledNotification($rejected, $limit, $since, $withMail));
    }
}
