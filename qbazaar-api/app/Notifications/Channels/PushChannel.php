<?php

declare(strict_types=1);

namespace App\Notifications\Channels;

use App\Models\User;
use App\Services\Push\PushDispatcher;
use App\Services\Push\PushMessage;
use Illuminate\Notifications\Notification;

/**
 * Push to every device of the user: web and Android over FCM, iOS over
 * APNs. Notifications opt in with the SendsPush trait, which lists this
 * channel in via() only when a provider is configured and the user has a
 * device it reaches.
 */
class PushChannel
{
    public function __construct(private readonly PushDispatcher $dispatcher) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! $notifiable instanceof User || ! method_exists($notification, 'toPush')) {
            return;
        }

        $message = $notification->toPush($notifiable);

        if ($message instanceof PushMessage) {
            $this->dispatcher->sendToUser($notifiable->id, $message);
        }
    }
}
