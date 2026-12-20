<?php

declare(strict_types=1);

namespace App\Services\Mailbox;

use App\Enums\IntegrationSetting;
use App\Services\Settings\IntegrationSettings;

/** Whether the mailbox can be used, from the email integration tab. */
class MailboxSettings
{
    public function __construct(private readonly IntegrationSettings $settings) {}

    public function isConfigured(): bool
    {
        return $this->usesResend()
            && (string) config('services.resend.key') !== ''
            && $this->settings->isSet(IntegrationSetting::RESEND_INBOX_ID);
    }

    public function inboxId(): string
    {
        return (string) $this->settings->get(IntegrationSetting::RESEND_INBOX_ID);
    }

    public function webhookSecret(): ?string
    {
        return $this->settings->get(IntegrationSetting::RESEND_WEBHOOK_SECRET);
    }

    // "smtp" or "log" means Resend is not the mail provider, so its inbox is not offered either.
    private function usesResend(): bool
    {
        return in_array($this->settings->get(IntegrationSetting::EMAIL_PROVIDER) ?? 'auto', ['auto', 'resend'], true);
    }
}
