<?php

declare(strict_types=1);

namespace App\Services\Sms;

use RuntimeException;

/**
 * A send that failed. `$retryable` separates outages (timeouts, 5xx, 429)
 * from rejections that a retry cannot fix (bad credentials, bad number).
 * The code and description are safe to store and show: never credentials,
 * numbers or message text.
 */
class SmsSendException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        public readonly string $description,
        public readonly bool $retryable = false,
    ) {
        parent::__construct($errorCode);
    }
}
