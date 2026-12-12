<?php

declare(strict_types=1);

namespace App\Services\Sms;

use App\Enums\SmsStatus;

final readonly class SmsDriverResult
{
    public function __construct(
        public ?string $providerMessageId,
        public SmsStatus $status = SmsStatus::SENT,
    ) {}
}
