<?php

declare(strict_types=1);

namespace App\Services\Mailbox;

/** Resend did not answer or failed on its side, so a write may or may not have happened. */
class MailboxUnavailableException extends MailboxException {}
