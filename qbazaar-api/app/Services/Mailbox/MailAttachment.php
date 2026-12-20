<?php

declare(strict_types=1);

namespace App\Services\Mailbox;

final readonly class MailAttachment
{
    public function __construct(
        public string $id,
        public string $filename,
        public ?int $size,
    ) {}
}
