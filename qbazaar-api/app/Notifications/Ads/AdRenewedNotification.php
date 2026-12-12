<?php

declare(strict_types=1);

namespace App\Notifications\Ads;

use App\Enums\Language;
use App\Enums\NotificationTopic;
use App\Models\Ad;
use App\Models\User;
use App\Notifications\Channels\PushChannel;
use App\Notifications\Concerns\DeliversOnNotificationsQueue;
use App\Notifications\Concerns\RespectsNotificationPreferences;
use App\Notifications\Concerns\SendsPush;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Confirms a renewal in the seller's inbox with the new expiry date, so a
 * renewal from another device or a double tap is visible. No email: the
 * seller just asked for it.
 */
class AdRenewedNotification extends Notification implements ShouldQueue
{
    use DeliversOnNotificationsQueue, Queueable, RespectsNotificationPreferences, SendsPush;

    public function __construct(public readonly Ad $ad) {}

    /**
     * @return array<int, string>
     */
    public function via(mixed $notifiable): array
    {
        $channels = $notifiable instanceof User ? ['database'] : [];

        if ($this->pushEnabledFor($notifiable)) {
            $channels[] = PushChannel::class;
        }

        return $this->withoutMutedChannels($notifiable, $channels);
    }

    protected function topic(): NotificationTopic
    {
        return NotificationTopic::LISTING_UPDATES;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(mixed $notifiable): array
    {
        $locale = $notifiable instanceof User && $notifiable->language instanceof Language
            ? $notifiable->language->value
            : (string) config('qbazaar.default_language', 'ar');

        return [
            'category' => 'ad.renewed',
            'title' => __('messages.notifications.ad_renewed.title', [], $locale),
            'body' => __('messages.notifications.ad_renewed.body', [
                'title' => $this->ad->title,
                'expires_at' => $this->expiryLabel($locale),
            ], $locale),
            'cta_url' => rtrim((string) config('qbazaar.web_url', config('app.url')), '/') . '/account/ads/' . $this->ad->id,
            'icon' => 'clock',
            'ad_id' => $this->ad->id,
            'expires_at' => $this->ad->expires_at?->toIso8601String(),
        ];
    }

    private function expiryLabel(string $locale): string
    {
        return $this->ad->expires_at
            ?->copy()
            ->setTimezone((string) config('qbazaar.timezone_display'))
            ->settings(['locale' => $locale])
            ->translatedFormat('j F Y, g:i A') ?? '';
    }
}
