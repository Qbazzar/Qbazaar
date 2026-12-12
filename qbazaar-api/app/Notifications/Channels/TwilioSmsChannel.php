<?php

declare(strict_types=1);

namespace App\Notifications\Channels;

use Illuminate\Notifications\Notification;

/**
 * @deprecated Kept for one release only. Notifications queued before the
 * provider-agnostic {@see SmsChannel} shipped carry this class name in their
 * payload; without it those jobs would fail instead of sending. Remove after
 * the queue has drained on production.
 */
class TwilioSmsChannel
{
    public function __construct(private readonly SmsChannel $channel) {}

    public function send(object $notifiable, Notification $notification): void
    {
        $this->channel->send($notifiable, $notification);
    }
}
