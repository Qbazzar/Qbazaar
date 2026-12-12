<?php

declare(strict_types=1);

namespace App\Services\Sms;

use App\Enums\SmsProvider;

interface SmsDriver
{
    public function provider(): SmsProvider;

    public function isConfigured(): bool;

    /**
     * @param string $reference our own id for the message; providers that
     *                          accept a client message id echo it back
     * @throws SmsSendException
     */
    public function send(string $to, OutboundSms $sms, string $reference): SmsDriverResult;
}
