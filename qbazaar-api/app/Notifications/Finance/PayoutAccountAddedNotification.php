<?php

declare(strict_types=1);

namespace App\Notifications\Finance;

use App\Enums\Language;
use App\Models\User;
use App\Notifications\Channels\PushChannel;
use App\Notifications\Concerns\DeliversOnNotificationsQueue;
use App\Notifications\Concerns\SendsPush;
use App\Services\Payments\PaymentsSwitch;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the owner a payout bank account was added, so one they did not add
 * is noticed before finance staff pay a withdrawal into it. A security
 * notice: it has no topic and cannot be muted. Only the last four
 * characters of the IBAN are shown.
 */
class PayoutAccountAddedNotification extends Notification implements ShouldQueue
{
    use DeliversOnNotificationsQueue, Queueable, SendsPush;

    public const CATEGORY = 'security.payout_account_added';

    public function __construct(
        public readonly string $bankAccountId,
        public readonly string $ibanLast4,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(mixed $notifiable): array
    {
        // Checked again here so a notice queued before the switch went off is dropped too.
        if (! app(PaymentsSwitch::class)->enabled()) {
            return [];
        }

        $channels = ['mail', 'database'];

        if ($this->pushEnabledFor($notifiable)) {
            $channels[] = PushChannel::class;
        }

        return $channels;
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        $locale = $this->localeOf($notifiable);

        $mail = (new MailMessage)
            ->subject($this->title($locale))
            ->line($this->body($locale));

        // The payout pages are hidden while payments are off, so there is nothing to open.
        return app(PaymentsSwitch::class)->enabled()
            ? $mail->action(__('messages.finance_notifications.payout_account_added.action', [], $locale), $this->bankAccountsUrl())
            : $mail;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(mixed $notifiable): array
    {
        $locale = $this->localeOf($notifiable);

        return [
            'category' => self::CATEGORY,
            'title' => $this->title($locale),
            'body' => $this->body($locale),
            'cta_url' => $this->bankAccountsUrl(),
            'icon' => 'shield-alert',
            'record_id' => $this->bankAccountId,
        ];
    }

    private function title(string $locale): string
    {
        return __('messages.finance_notifications.payout_account_added.title', [], $locale);
    }

    private function body(string $locale): string
    {
        return __('messages.finance_notifications.payout_account_added.body', ['last4' => $this->ibanLast4], $locale);
    }

    private function bankAccountsUrl(): string
    {
        $path = app(PaymentsSwitch::class)->enabled() ? '/account/wallet/bank-accounts' : '/account/notifications';

        return rtrim((string) config('qbazaar.web_url', config('app.url')), '/') . $path;
    }

    private function localeOf(mixed $notifiable): string
    {
        return $notifiable instanceof User && $notifiable->language instanceof Language
            ? $notifiable->language->value
            : (string) config('qbazaar.default_language', 'ar');
    }
}
