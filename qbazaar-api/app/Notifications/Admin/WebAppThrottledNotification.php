<?php

declare(strict_types=1);

namespace App\Notifications\Admin;

use App\Notifications\Concerns\DeliversOnNotificationsQueue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * Tells super admins that the web server is being throttled by the API, so
 * visitors are seeing 404 on pages that exist.
 */
class WebAppThrottledNotification extends Notification implements ShouldQueue
{
    use DeliversOnNotificationsQueue, Queueable;

    public function __construct(
        public readonly int $rejected,
        public readonly int $limit,
        public readonly string $since,
        public readonly bool $withMail = true,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(mixed $notifiable): array
    {
        return $this->withMail ? ['database', 'mail'] : ['database'];
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        $locale = $this->adminLocale();

        return (new MailMessage)
            ->error()
            ->subject(__('admin.web_app_throttle_alert.title', [], $locale))
            ->line($this->body($locale));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(mixed $notifiable): array
    {
        $locale = $this->adminLocale();

        return [
            'category' => 'admin.web_app_throttled',
            'title' => __('admin.web_app_throttle_alert.title', [], $locale),
            'body' => $this->body($locale),
            'cta_url' => null,
            'icon' => 'shield-alert',
            'rejected' => $this->rejected,
            'limit' => $this->limit,
        ];
    }

    private function body(string $locale): string
    {
        return __('admin.web_app_throttle_alert.body', [
            'count' => $this->rejected,
            'limit' => $this->limit,
            'time' => Carbon::parse($this->since)->setTimezone('Asia/Qatar')->format('Y-m-d H:i'),
        ], $locale);
    }

    private function adminLocale(): string
    {
        return (string) config('app.admin_locale', 'ar');
    }
}
