<?php

declare(strict_types=1);

namespace App\Notifications\Admin;

use App\Notifications\Concerns\DeliversOnNotificationsQueue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the other super admins that the account sellers pay into was changed,
 * so a swap done with a stolen session is noticed. The platform IBAN and
 * beneficiary are shown to every signed-in seller, so the full values are
 * safe to include.
 */
class PlatformBankAccountChangedNotification extends Notification implements ShouldQueue
{
    use DeliversOnNotificationsQueue, Queueable;

    /**
     * @param array{old: ?string, new: ?string} $iban
     * @param array{old: ?string, new: ?string} $beneficiary
     */
    public function __construct(
        public readonly string $actorName,
        public readonly string $changedAt,
        public readonly array $iban,
        public readonly array $beneficiary,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(mixed $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        $locale = $this->adminLocale();

        return (new MailMessage)
            ->subject($this->title($locale))
            ->line($this->body($locale))
            ->line(__('admin.integrations.bank_alert.iban', $this->pair($this->iban), $locale))
            ->line(__('admin.integrations.bank_alert.beneficiary', $this->pair($this->beneficiary), $locale))
            ->line(__('admin.integrations.bank_alert.not_you', [], $locale));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(mixed $notifiable): array
    {
        $locale = $this->adminLocale();

        return [
            'category' => 'admin.bank_account_changed',
            'title' => $this->title($locale),
            'body' => $this->body($locale) . ' '
                . __('admin.integrations.bank_alert.iban', $this->pair($this->iban), $locale) . ' '
                . __('admin.integrations.bank_alert.beneficiary', $this->pair($this->beneficiary), $locale),
            'cta_url' => route('admin.settings.edit') . '#bank',
            'icon' => 'shield-alert',
            'actor' => $this->actorName,
            'changed_at' => $this->changedAt,
            'iban' => $this->iban,
            'beneficiary' => $this->beneficiary,
        ];
    }

    private function title(string $locale): string
    {
        return __('admin.integrations.bank_alert.title', [], $locale);
    }

    private function body(string $locale): string
    {
        return __('admin.integrations.bank_alert.body', ['actor' => $this->actorName, 'at' => $this->changedAt], $locale);
    }

    /**
     * @param array{old: ?string, new: ?string} $change
     * @return array{old: string, new: string}
     */
    private function pair(array $change): array
    {
        return ['old' => self::isolate($change['old']), 'new' => self::isolate($change['new'])];
    }

    /**
     * Wraps a Latin value in first-strong isolates so it keeps its own order
     * inside Arabic text and does not reorder the words around it.
     */
    private static function isolate(?string $value): string
    {
        return "\u{2068}" . ($value ?? '-') . "\u{2069}";
    }

    private function adminLocale(): string
    {
        return (string) config('app.admin_locale', 'ar');
    }
}
