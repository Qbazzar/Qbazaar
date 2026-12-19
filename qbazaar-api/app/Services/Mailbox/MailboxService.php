<?php

declare(strict_types=1);

namespace App\Services\Mailbox;

use App\Models\User;
use App\Services\Admin\AdminAuditLogger;
use Closure;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * The panel's view of the support mailbox. Reads are cached briefly under a
 * version number, so the webhook (or a reply) invalidates every cached page
 * with one increment and no cache tags are needed.
 */
class MailboxService
{
    public const string FOLDER_INBOX = 'inbox';

    private const string VERSION_KEY = 'mailbox:version';

    // Failure is remembered for a moment so a Resend outage costs one call, not one per page view.
    private const int FAILURE_TTL = 15;

    public function __construct(
        private readonly InboxProvider $provider,
        private readonly MailboxSettings $settings,
        private readonly Cache $cache,
        private readonly AdminAuditLogger $audit,
    ) {}

    public function isConfigured(): bool
    {
        return $this->settings->isConfigured();
    }

    /**
     * @throws MailboxException
     */
    public function threads(string $folder, bool $unreadOnly, ?string $after, ?string $before): ThreadPage
    {
        $perPage = (int) config('qbazaar.mailbox.per_page');
        $key = $this->key('threads', [$folder, $unreadOnly, $after, $before, $perPage]);

        return $this->remember($key, fn (): ThreadPage => $this->provider->threads($folder, $unreadOnly ? false : null, $perPage, $after, $before));
    }

    /**
     * Unread threads in the inbox folder, capped at the scan limit. Null when
     * Resend cannot be reached, so the badge hides instead of erroring.
     */
    public function unreadCount(): ?int
    {
        if (! $this->isConfigured()) {
            return null;
        }

        $key = $this->key('unread', []);
        $cached = $this->cache->get($key);

        if ($cached !== null) {
            return $cached < 0 ? null : (int) $cached;
        }

        try {
            $limit = (int) config('qbazaar.mailbox.unread_scan_limit');
            $count = count($this->provider->threads(self::FOLDER_INBOX, false, $limit, null, null)->threads);
            $this->cache->put($key, $count, $this->ttl());

            return $count;
        } catch (MailboxException) {
            $this->cache->put($key, -1, self::FAILURE_TTL);

            return null;
        }
    }

    /**
     * @return list<MailMessage> oldest first
     *
     * @throws MailboxException
     */
    public function messages(string $threadId): array
    {
        return $this->remember($this->key('messages', [$threadId]), fn (): array => $this->provider->messages($threadId));
    }

    /** Best effort: a failed mark must not stop staff reading the mail. */
    public function markRead(string $threadId): void
    {
        try {
            $this->provider->markRead($threadId);
            $this->bust();
        } catch (MailboxException) {
            // The thread simply stays unread.
        }
    }

    /**
     * The body is sent and forgotten: the audit entry names who answered which thread, never what was said.
     *
     * @throws MailboxException
     */
    public function reply(User $staff, string $threadId, string $messageId, string $text, string $idempotencyKey): void
    {
        $this->provider->reply($threadId, $messageId, $text, $idempotencyKey);
        $this->bust();
        $this->audit->record($staff, 'admin.mail.reply', null, ['thread_id' => $threadId, 'message_id' => $messageId]);
    }

    /**
     * Only an attachment that really belongs to the thread is resolved, so a
     * guessed id from another mailbox cannot be fetched through this panel.
     *
     * @throws MailboxException
     */
    public function attachmentUrl(string $threadId, string $messageId, string $attachmentId): string
    {
        foreach ($this->messages($threadId) as $message) {
            if ($message->id !== $messageId) {
                continue;
            }

            foreach ($message->attachments as $attachment) {
                if ($attachment->id === $attachmentId) {
                    return $this->provider->attachmentUrl($messageId, $attachmentId);
                }
            }
        }

        throw new MailboxException('Attachment not found in this thread.');
    }

    public function bust(): void
    {
        $this->cache->add(self::VERSION_KEY, 1, 86400 * 30);
        $this->cache->increment(self::VERSION_KEY);
    }

    /**
     * @template T
     * @param Closure(): T $load
     * @return T
     */
    private function remember(string $key, Closure $load): mixed
    {
        return $this->cache->remember($key, $this->ttl(), $load);
    }

    /**
     * @param list<mixed> $parts
     */
    private function key(string $kind, array $parts): string
    {
        $version = (int) $this->cache->get(self::VERSION_KEY, 1);

        return 'mailbox:' . $version . ':' . $kind . ':' . md5(json_encode($parts) ?: '');
    }

    private function ttl(): int
    {
        return max(1, (int) config('qbazaar.mailbox.cache_seconds'));
    }
}
