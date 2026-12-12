<?php

declare(strict_types=1);

namespace App\Enums;

enum SmsStatus: string
{
    case PENDING = 'pending';
    case SENT = 'sent';
    case DELIVERED = 'delivered';
    case FAILED = 'failed';

    public function isFinal(): bool
    {
        return $this === self::DELIVERED || $this === self::FAILED;
    }
}
