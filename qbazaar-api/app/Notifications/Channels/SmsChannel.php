<?php

declare(strict_types=1);

namespace App\Notifications\Channels;

use App\Notifications\OtpNotification;
use App\Services\Sms\OutboundSms;
use App\Services\Sms\SmsSender;
use App\Services\Sms\SmsSendException;
use Illuminate\Notifications\Notification;

/**
 * Bridges Laravel's Notification system to whichever SMS provider is
 * selected in Admin, Settings, SMS (see {@see SmsSender}).
 *
 * Notifications opt in by listing `SmsChannel::class` in `via()`, and by
 * implementing `toSms($notifiable): OutboundSms` and
 * `routeNotificationForSms($notifiable): string`.
 */
class SmsChannel
{
    public function __construct(private readonly SmsSender $sender) {}

    /**
     * Retryable failures (timeouts, 5xx) are rethrown so the queue backs off
     * and tries again; anything a retry cannot fix is already recorded in the
     * SMS log and never reaches the user.
     */
    public function send(object $notifiable, Notification $notification): void
    {
        if (! method_exists($notification, 'toSms')) {
            return;
        }

        $to = $this->resolveRecipient($notifiable, $notification);
        if ($to === null) {
            return;
        }

        /** @var OutboundSms $sms */
        $sms = $notification->toSms($notifiable);

        try {
            $this->sender->send($to, $sms);
        } catch (SmsSendException $e) {
            if ($e->retryable || ($notification instanceof OtpNotification && $notification->reportFailure)) {
                throw $e;
            }
        }
    }

    private function resolveRecipient(object $notifiable, Notification $notification): ?string
    {
        if (method_exists($notification, 'routeNotificationForSms')) {
            $candidate = $notification->routeNotificationForSms($notifiable);
            if (is_string($candidate) && $candidate !== '') {
                return $candidate;
            }
        }

        if (method_exists($notifiable, 'routeNotificationFor')) {
            $candidate = $notifiable->routeNotificationFor('sms', $notification);
            if (is_string($candidate) && $candidate !== '') {
                return $candidate;
            }
        }

        return null;
    }
}
