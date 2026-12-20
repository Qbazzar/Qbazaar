<?php

declare(strict_types=1);

namespace App\Services\Mailbox;

/**
 * What the panel needs from a hosted mailbox. Resend Inboxes are in private
 * beta, so the panel depends on this contract and not on their endpoints.
 */
interface InboxProvider
{
    /** @throws MailboxException */
    public function threads(string $folder, ?bool $read, int $limit, ?string $after, ?string $before, bool $quick = false): ThreadPage;

    /**
     * Oldest first.
     *
     * @return list<MailMessage>
     *
     * @throws MailboxException
     */
    public function messages(string $threadId): array;

    /** @throws MailboxException */
    public function markRead(string $threadId): void;

    /** @throws MailboxException */
    public function reply(string $threadId, string $messageId, string $text, string $idempotencyKey): void;

    /**
     * A short-lived https URL to download one attachment from.
     *
     * @throws MailboxException
     */
    public function attachmentUrl(string $messageId, string $attachmentId): string;
}
