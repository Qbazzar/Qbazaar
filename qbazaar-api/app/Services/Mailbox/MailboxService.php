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

    private const string REPLY_PREFIX = 'mailbox:reply:';

    private const int REPLY_GUARD_TTL = 600;

    private const int REFRESH_LOCK_TTL = 10;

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
     * Unread threads in the inbox folder, capped at the scan limit. Never waits
     * on Resend: a cold or busted cache answers with the last known value (or
     * null, which hides the badge) and refreshes after the response is sent.
     */
    public function unreadCount(): ?int
    {
        if (! $this->isConfigured()) {
            return null;
        }

        $fresh = $this->cache->get($this->key('unread', []));

        if ($fresh !== null) {
            return $fresh < 0 ? $this->lastKnownUnread() : (int) $fresh;
        }

        $this->scheduleUnreadRefresh();

        return $this->lastKnownUnread();
    }

    /** Fetches the badge number with the quick profile; failure is cached briefly so an outage costs one call. */
    public function refreshUnread(): void
    {
        $key = $this->key('unread', []);

        if (! $this->isConfigured() || $this->cache->has($key) || ! $this->cache->add($this->refreshLockKey(), 1, self::REFRESH_LOCK_TTL)) {
            return;
        }

        try {
            $limit = (int) config('qbazaar.mailbox.unread_scan_limit');
            $count = count($this->provider->threads(self::FOLDER_INBOX, false, $limit, null, null, quick: true)->threads);
            $this->cache->put($key, $count, $this->ttl());
            $this->cache->put($this->staleUnreadKey(), $count, (int) config('qbazaar.mailbox.unread_stale_seconds'));
        } catch (MailboxException) {
            $this->cache->put($key, -1, $this->failureTtl());
        } finally {
            $this->cache->forget($this->refreshLockKey());
        }
    }

    private function scheduleUnreadRefresh(): void
    {
        if (! $this->cache->has($this->refreshLockKey())) {
            app()->terminating(fn () => $this->refreshUnread());
        }
    }

    private function lastKnownUnread(): ?int
    {
        $stale = $this->cache->get($this->staleUnreadKey());

        return $stale === null ? null : (int) $stale;
    }

    private function refreshLockKey(): string
    {
        return 'mailbox:unread-refresh:' . $this->inboxHash();
    }

    private function staleUnreadKey(): string
    {
        return 'mailbox:unread-stale:' . $this->inboxHash();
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
     * A local guard stops a double submit without depending on Resend honouring the idempotency key.
     * A provider failure that may have delivered the mail (timeout, 5xx) keeps the guard and is rethrown
     * as MailboxUnavailableException so the panel can say "maybe sent"; any other failure releases it.
     *
     * @throws MailboxException
     */
    public function reply(User $staff, string $threadId, string $messageId, string $text, string $idempotencyKey): void
    {
        $this->assertMessageInThread($threadId, $messageId);

        $guard = self::REPLY_PREFIX . $idempotencyKey;

        if (! $this->cache->add($guard, 1, self::REPLY_GUARD_TTL)) {
            throw new DuplicateReplyException('This reply was already submitted.');
        }

        try {
            $this->provider->reply($threadId, $messageId, $text, $idempotencyKey);
        } catch (MailboxUnavailableException $e) {
            throw $e;
        } catch (MailboxException $e) {
            $this->cache->forget($guard);

            throw $e;
        }

        $this->bust();
        $this->audit->record($staff, 'admin.mail.reply', null, ['thread_id' => $threadId, 'message_id' => $messageId]);
    }

    /** @throws MailboxException */
    private function assertMessageInThread(string $threadId, string $messageId): void
    {
        foreach ($this->messages($threadId) as $message) {
            if ($message->id === $messageId) {
                return;
            }
        }

        throw new MailboxException('Message not found in this thread.');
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
     * A failed load is remembered for a moment under a sibling key, so an outage
     * or a beta 403/404 costs one provider call, not one per page view.
     *
     * @template T
     * @param Closure(): T $load
     * @return T
     *
     * @throws MailboxException
     */
    private function remember(string $key, Closure $load): mixed
    {
        $failureKey = $key . ':failed';

        if ($this->cache->has($failureKey)) {
            throw new MailboxException('The mailbox failed a moment ago.');
        }

        try {
            return $this->cache->remember($key, $this->ttl(), $load);
        } catch (MailboxException $e) {
            $this->cache->put($failureKey, 1, $this->failureTtl());

            throw $e;
        }
    }

    /**
     * The inbox id is part of the key, so pointing the panel at another inbox never shows the old one's mail.
     *
     * @param list<mixed> $parts
     */
    private function key(string $kind, array $parts): string
    {
        $version = (int) $this->cache->get(self::VERSION_KEY, 1);

        return 'mailbox:' . $version . ':' . $kind . ':' . $this->inboxHash() . ':' . md5(json_encode($parts) ?: '');
    }

    private function inboxHash(): string
    {
        return md5($this->settings->inboxId());
    }

    private function failureTtl(): int
    {
        return max(1, (int) config('qbazaar.mailbox.failure_cache_seconds'));
    }

    private function ttl(): int
    {
        return max(1, (int) config('qbazaar.mailbox.cache_seconds'));
    }
}
