<?php

declare(strict_types=1);

namespace App\Services\Sms;

use App\Enums\SmsProvider;

/**
 * Picks the driver from the "SMS provider" setting. Unset or "auto" keeps the
 * behaviour from before the setting existed: Twilio when it is configured,
 * otherwise the log driver.
 */
class SmsDriverManager
{
    public function __construct(
        private readonly LogSmsDriver $log,
        private readonly TwilioSmsDriver $twilio,
        private readonly InfobipSmsDriver $infobip,
    ) {}

    public function resolve(): SmsDriver
    {
        return match (SmsProvider::tryFrom((string) config('services.sms.driver', ''))) {
            SmsProvider::INFOBIP => $this->infobip,
            SmsProvider::LOG => $this->log,
            default => $this->twilio->isConfigured() ? $this->twilio : $this->log,
        };
    }
}
