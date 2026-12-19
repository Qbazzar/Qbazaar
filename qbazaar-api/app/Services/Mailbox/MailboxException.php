<?php

declare(strict_types=1);

namespace App\Services\Mailbox;

use RuntimeException;

/** The mailbox provider could not answer; the message is safe to show staff. */
class MailboxException extends RuntimeException {}
