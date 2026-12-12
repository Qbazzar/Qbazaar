<?php

declare(strict_types=1);

namespace App\Services\Sms;

use App\Enums\SmsProvider;
use Illuminate\Support\Facades\Log;

/**
 * Dev mode: nothing leaves the server. Outside production the text is logged
 * so a developer can read the code; in production it never is.
 */
class LogSmsDriver implements SmsDriver
{
    public function provider(): SmsProvider
    {
        return SmsProvider::LOG;
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function send(string $to, OutboundSms $sms, string $reference): SmsDriverResult
    {
        Log::info('sms.log_driver', [
            'to' => PhoneMask::mask($to),
            'purpose' => $sms->purpose->value,
            'body' => app()->isProduction() ? '[hidden in production]' : $sms->body,
        ]);

        return new SmsDriverResult($reference);
    }
}
