<?php

declare(strict_types=1);

namespace App\Notifications\Admin;

use App\Notifications\Concerns\DeliversOnNotificationsQueue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Tells the staff who manage integrations that the day's SMS budget is used
 * up and sending is paused until tomorrow. Inbox only: it must not cost a
 * message or depend on the channel that just ran out.
 */
class SmsBudgetReachedNotification extends Notification implements ShouldQueue
{
    use DeliversOnNotificationsQueue, Queueable;

    public function __construct(public readonly int $budget) {}

    /**
     * @return array<int, string>
     */
    public function via(mixed $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(mixed $notifiable): array
    {
        $locale = (string) config('app.admin_locale', 'ar');

        return [
            'category' => 'admin.sms_budget_reached',
            'title' => __('admin.sms_budget_alert.title', [], $locale),
            'body' => __('admin.sms_budget_alert.body', ['budget' => $this->budget], $locale),
            'cta_url' => route('admin.settings.edit'),
            'icon' => 'shield-alert',
            'budget' => $this->budget,
        ];
    }
}
