<?php

declare(strict_types=1);

namespace App\Enums;

enum SmsStatus: string
{
    case PENDING = 'pending';
    case SENT = 'sent';
    case DELIVERED = 'delivered';
    case FAILED = 'failed';
    /** Sent, but no delivery report ever came back; a late report can still settle it. */
    case UNKNOWN = 'unknown';
    /** The recipient is a demo account: no provider was called. */
    case SKIPPED_DEMO = 'skipped_demo';

    public function isFinal(): bool
    {
        return $this === self::DELIVERED || $this === self::FAILED || $this === self::SKIPPED_DEMO;
    }
}
