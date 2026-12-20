<?php

declare(strict_types=1);

namespace App\Services\Mailbox;

use Carbon\CarbonImmutable;

final readonly class MailMessage
{
    /**
     * @param list<string> $to
     * @param list<MailAttachment> $attachments
     */
    public function __construct(
        public string $id,
        public bool $inbound,
        public string $from,
        public array $to,
        public string $subject,
        public ?string $html,
        public ?string $text,
        public array $attachments,
        public bool $read,
        public ?CarbonImmutable $receivedAt,
    ) {}
}
