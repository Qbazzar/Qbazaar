<?php

declare(strict_types=1);

namespace App\Notifications\Finance;

use App\Enums\FinanceNotice;
use App\Enums\Language;
use App\Models\User;
use App\Notifications\Channels\PushChannel;
use App\Notifications\Concerns\DeliversOnNotificationsQueue;
use App\Notifications\Concerns\HeldWhilePaymentsOff;
use App\Notifications\Concerns\SendsPush;
use App\Services\Payments\PaymentsSwitch;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a user what happened to their money: a settlement or withdrawal
 * was received, approved, paid or rejected. Money notices have no topic,
 * so they cannot be muted, like account and security notices.
 */
class WalletActivityNotification extends Notification implements ShouldQueue
{
    use DeliversOnNotificationsQueue, HeldWhilePaymentsOff, Queueable, SendsPush;

    /**
     * @param array{amount: string, reason?: string|null, reference?: string|null} $params
     */
    public function __construct(
        public readonly FinanceNotice $notice,
        public readonly string $recordId,
        public readonly array $params,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(mixed $notifiable): array
    {
        if ($this->heldBack()) {
            return [];
        }

        $channels = ['mail', 'database'];

        if ($this->pushEnabledFor($notifiable)) {
            $channels[] = PushChannel::class;
        }

        return $channels;
    }

    /** Every money notice is about a screen that is hidden while payments are off. */
    protected function concernsMoney(): bool
    {
        return true;
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        $locale = $this->localeOf($notifiable);

        $mail = (new MailMessage)
            ->subject($this->title($locale))
            ->line($this->body($locale));

        // The wallet pages are hidden while payments are off, so there is nothing to open.
        return app(PaymentsSwitch::class)->enabled()
            ? $mail->action(__('messages.finance_notifications.action', [], $locale), $this->walletUrl())
            : $mail;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(mixed $notifiable): array
    {
        $locale = $this->localeOf($notifiable);

        return [
            'category' => $this->notice->category(),
            'title' => $this->title($locale),
            'body' => $this->body($locale),
            'cta_url' => $this->walletUrl(),
            'icon' => 'wallet',
            'record_id' => $this->recordId,
        ];
    }

    private function title(string $locale): string
    {
        return __("messages.finance_notifications.{$this->notice->value}.title", [], $locale);
    }

    private function body(string $locale): string
    {
        return __("messages.finance_notifications.{$this->notice->value}.body", [
            'amount' => $this->params['amount'],
            'reason' => $this->params['reason'] ?? '',
            'reference' => $this->params['reference'] ?? '',
        ], $locale);
    }

    private function walletUrl(): string
    {
        $path = app(PaymentsSwitch::class)->enabled() ? '/account/wallet' : '/account/notifications';

        return rtrim((string) config('qbazaar.web_url', config('app.url')), '/') . $path;
    }

    private function localeOf(mixed $notifiable): string
    {
        return $notifiable instanceof User && $notifiable->language instanceof Language
            ? $notifiable->language->value
            : (string) config('qbazaar.default_language', 'ar');
    }
}
