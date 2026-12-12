<?php

declare(strict_types=1);

namespace App\Services\Sms;

use App\Enums\SmsPurpose;

/**
 * What a notification wants sent. The text is never logged or stored.
 */
final readonly class OutboundSms
{
    public function __construct(
        public string $body,
        public SmsPurpose $purpose = SmsPurpose::OTP,
    ) {}
}
