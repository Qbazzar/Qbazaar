<?php

declare(strict_types=1);

namespace App\Services\Mailbox;

/** The same reply form was submitted twice; the first submission owns the send. */
class DuplicateReplyException extends MailboxException {}
