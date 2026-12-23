<?php

declare(strict_types=1);

namespace App\Notifications\Account;

use App\Notifications\Concerns\DeliversOnNotificationsQueue;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to the OLD address when a staff member's email changes. It carries no new address
 * and no network details: it only tells the real owner that a change happened and when.
 */
class StaffEmailChangedNotification extends Notification implements ShouldQueue
{
    use DeliversOnNotificationsQueue, Queueable;

    public function __construct(
        public readonly CarbonImmutable $changedAt,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $when = $this->changedAt->setTimezone('Asia/Qatar')->format('Y-m-d H:i');

        return (new MailMessage)
            ->subject(__('messages.account_change.staff_email_changed.subject'))
            ->line(__('messages.account_change.staff_email_changed.line_intro', ['when' => $when]))
            ->line(__('messages.account_change.staff_email_changed.line_not_you'));
    }
}
