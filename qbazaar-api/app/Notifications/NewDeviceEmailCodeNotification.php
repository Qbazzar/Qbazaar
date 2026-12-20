<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\Language;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The new-device code by email, for accounts that cannot get it by SMS. It is
 * sent on the spot (never queued): the sign-in waits on it, and a failed send
 * must reach the caller. The body holds the code only, no link.
 */
class NewDeviceEmailCodeNotification extends Notification
{
    public function __construct(
        public readonly string $code,
        public readonly int $expiresInSeconds,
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
        $locale = $this->resolveLocale($notifiable);

        return (new MailMessage)
            ->subject(__('auth.device_code.mail.subject', ['code' => $this->code], $locale))
            ->greeting(__('auth.device_code.mail.greeting', [], $locale))
            ->line(__('auth.device_code.mail.line_code', ['code' => $this->code], $locale))
            ->line(__('auth.device_code.mail.line_expires', ['minutes' => (int) ceil($this->expiresInSeconds / 60)], $locale))
            ->line(__('auth.device_code.mail.line_ignore', [], $locale))
            ->salutation(__('auth.mail.salutation', [], $locale));
    }

    private function resolveLocale(object $notifiable): string
    {
        if ($notifiable instanceof User && $notifiable->language instanceof Language) {
            return $notifiable->language->value;
        }

        return (string) config('qbazaar.default_language', 'ar');
    }
}
