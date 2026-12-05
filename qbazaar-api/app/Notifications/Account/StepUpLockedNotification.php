<?php

declare(strict_types=1);

namespace App\Notifications\Account;

use App\Models\User;
use App\Notifications\Concerns\DeliversOnNotificationsQueue;
use App\Notifications\Concerns\ResolvesRecipientLocale;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the owner that confirming account changes is paused after too many
 * failed attempts, so a session they do not control is noticed. The text
 * names neither the change nor the proof that was tried. A security notice:
 * it has no topic and cannot be muted.
 */
class StepUpLockedNotification extends Notification implements ShouldQueue
{
    use DeliversOnNotificationsQueue, Queueable, ResolvesRecipientLocale;

    public const CATEGORY = 'security.step_up_locked';

    public function __construct(public readonly int $minutes) {}

    /**
     * @return list<string>
     */
    public function via(mixed $notifiable): array
    {
        $hasEmail = $notifiable instanceof User && $notifiable->email !== null && $notifiable->email !== '';

        return $hasEmail ? ['mail', 'database'] : ['database'];
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        $locale = $this->recipientLocale($notifiable);

        return (new MailMessage)
            ->subject($this->title($locale))
            ->line($this->body($locale))
            ->action(__('messages.notifications.step_up_locked.action', [], $locale), $this->sessionsUrl());
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(mixed $notifiable): array
    {
        $locale = $this->recipientLocale($notifiable);

        return [
            'category' => self::CATEGORY,
            'title' => $this->title($locale),
            'body' => $this->body($locale),
            'cta_url' => $this->sessionsUrl(),
            'icon' => 'shield-alert',
        ];
    }

    private function title(string $locale): string
    {
        return __('messages.notifications.step_up_locked.title', [], $locale);
    }

    private function body(string $locale): string
    {
        $duration = trans_choice('messages.notifications.step_up_locked.duration', $this->minutes, [], $locale);

        return __('messages.notifications.step_up_locked.body', ['duration' => $duration], $locale);
    }

    private function sessionsUrl(): string
    {
        return rtrim((string) config('qbazaar.web_url', config('app.url')), '/') . '/account/sessions';
    }
}
