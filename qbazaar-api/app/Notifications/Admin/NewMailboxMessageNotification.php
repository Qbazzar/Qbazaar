<?php

declare(strict_types=1);

namespace App\Notifications\Admin;

use App\Notifications\Concerns\DeliversOnNotificationsQueue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Bell entry for staff who can read the support mailbox. It names no sender
 * or subject: mail content stays in Resend, not in our notifications table.
 */
class NewMailboxMessageNotification extends Notification implements ShouldQueue
{
    use DeliversOnNotificationsQueue, Queueable;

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
            'category' => 'mailbox.new_message',
            'title' => __('admin.mailbox.notification.title', [], $locale),
            'body' => __('admin.mailbox.notification.body', [], $locale),
            'cta_url' => route('admin.mail.index'),
            'icon' => 'inbox',
        ];
    }
}
