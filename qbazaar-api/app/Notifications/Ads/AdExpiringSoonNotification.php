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
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent once when an ad enters the expiry warning window. Encourages a
 * one-click renewal so listings don't drop out of search.
 */
class AdExpiringSoonNotification extends Notification implements ShouldQueue
{
    use DeliversOnNotificationsQueue, Queueable, RespectsNotificationPreferences, SendsPush;

    public function __construct(public readonly Ad $ad) {}

    /** One reminder per ad on the device: a later one replaces the earlier. */
    protected function pushCollapseKey(): string
    {
        return 'ad-expiring:' . $this->ad->id;
    }

    /**
     * @return array<int, string>
     */
    public function via(mixed $notifiable): array
    {
        $channels = $notifiable instanceof User
            ? ['mail', 'database']
            : ['mail'];

        if ($this->pushEnabledFor($notifiable)) {
            $channels[] = PushChannel::class;
        }

        return $this->withoutMutedChannels($notifiable, $channels);
    }

    protected function topic(): NotificationTopic
    {
        return NotificationTopic::LISTING_UPDATES;
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        $locale = $this->resolveLocale($notifiable);

        return (new MailMessage)
            ->subject(__('messages.ad_notifications.expiring_soon.subject', [], $locale))
            ->greeting(__('messages.ad_notifications.expiring_soon.greeting', [], $locale))
            ->line(__('messages.ad_notifications.expiring_soon.line_intro', [
                'title' => $this->ad->title,
                'expires_at' => $this->expiryLabel($locale),
            ], $locale))
            ->action(__('messages.ad_notifications.expiring_soon.action', [], $locale), $this->renewUrl())
            ->line(__('messages.ad_notifications.expiring_soon.line_outro', [
                'days' => (int) config('qbazaar.ads.lifetime_days', 30),
            ], $locale));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(mixed $notifiable): array
    {
        $locale = $this->resolveLocale($notifiable);

        return [
            'category' => 'ad.expiring_soon',
            'title' => __('messages.notifications.ad_expiring_soon.title', [], $locale),
            'body' => __('messages.notifications.ad_expiring_soon.body', [
                'title' => $this->ad->title,
                'expires_at' => $this->expiryLabel($locale),
            ], $locale),
            'cta_url' => $this->renewUrl(),
            'icon' => 'clock',
            'ad_id' => $this->ad->id,
            'expires_at' => $this->ad->expires_at?->toIso8601String(),
        ];
    }

    /**
     * Sellers read this in their own language and in Qatar time, not the UTC the column is stored in.
     */
    private function expiryLabel(string $locale): string
    {
        return $this->ad->expires_at
            ?->copy()
            ->setTimezone((string) config('qbazaar.timezone_display'))
            ->settings(['locale' => $locale])
            ->translatedFormat('j F Y, g:i A') ?? '';
    }

    private function renewUrl(): string
    {
        return rtrim((string) config('qbazaar.web_url', config('app.url')), '/') . '/account/ads/' . $this->ad->id;
    }

    private function resolveLocale(mixed $notifiable): string
    {
        if ($notifiable instanceof User) {
            return $notifiable->language instanceof Language
                ? $notifiable->language->value
                : (string) config('qbazaar.default_language', 'ar');
        }

        return (string) config('qbazaar.default_language', 'ar');
    }
}
