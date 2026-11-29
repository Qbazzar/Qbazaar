<?php

declare(strict_types=1);

namespace App\Notifications\Concerns;

use App\Models\DeviceToken;
use App\Models\User;
use App\Services\Push\PushConfiguration;
use App\Services\Push\PushMessage;

/**
 * Adds push delivery (PushChannel) to an existing notification.
 *
 * The push derives from the SAME toArray() data the database channel
 * persists, so a push and the in-app bell feed can never disagree.
 *
 * Gated on a provider being configured (FCM for web and Android, APNs for
 * iOS) and the user having a device it reaches: without that, via() never
 * lists the channel and no push job is queued at all.
 */
trait SendsPush
{
    /**
     * The canonical payload both the database channel and toPush() build from.
     *
     * @return array<string, mixed>
     */
    abstract public function toArray(mixed $notifiable): array;

    /**
     * Should this notifiable receive a push for this notification?
     */
    protected function pushEnabledFor(object $notifiable): bool
    {
        // Only Users own device tokens — AnonymousNotifiable and admin test
        // sends have no deviceTokens() relation to route through.
        if (! $notifiable instanceof User) {
            return false;
        }

        $platforms = app(PushConfiguration::class)->platforms();

        if ($platforms === []) {
            return false;
        }

        // Fan-outs eager-load the devices; otherwise one EXISTS query.
        return $notifiable->relationLoaded('deviceTokens')
            ? $notifiable->deviceTokens->contains(fn (DeviceToken $device): bool => in_array($device->platform->value, $platforms, true))
            : $notifiable->deviceTokens()->whereIn('platform', $platforms)->exists();
    }

    public function toPush(object $notifiable): PushMessage
    {
        return PushMessage::fromPayload($this->toArray($notifiable), $this->pushCollapseKey());
    }

    /**
     * Pushes that share a key replace each other on the device. Null keeps
     * every push, as the web does.
     */
    protected function pushCollapseKey(): ?string
    {
        return null;
    }
}
