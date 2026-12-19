<?php

declare(strict_types=1);

namespace App\Services\Mailbox;

use Carbon\CarbonImmutable;

final readonly class MailThread
{
    public function __construct(
        public string $id,
        public string $subject,
        public string $from,
        public int $emailCount,
        public bool $read,
        public bool $hasAttachment,
        public string $folder,
        public ?CarbonImmutable $receivedAt,
    ) {}
}
