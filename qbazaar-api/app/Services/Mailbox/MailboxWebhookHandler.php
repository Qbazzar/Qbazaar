<?php

declare(strict_types=1);

namespace App\Services\Mailbox;

use App\Notifications\Admin\NewMailboxMessageNotification;
use App\Services\Admin\StaffDirectory;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Reacts to a verified inbox event: drops the cached lists so the next page
 * view is fresh, and tells staff once per burst of mail.
 */
class MailboxWebhookHandler
{
    private const string NOTIFY_LOCK = 'mailbox:notify-lock';

    private const string SEEN_PREFIX = 'mailbox:webhook-seen:';

    public function __construct(
        private readonly MailboxService $mailbox,
        private readonly Cache $cache,
        private readonly StaffDirectory $staff,
    ) {}

    /**
     * Returns false for a delivery already handled (Svix retries on timeouts).
     *
     * @param array<string, mixed> $event
     */
    public function handle(string $deliveryId, array $event): bool
    {
        $seenKey = self::SEEN_PREFIX . $deliveryId;

        if (! $this->cache->add($seenKey, 1, 3600)) {
            return false;
        }

        try {
            $this->process($event);
        } catch (Throwable $e) {
            // Released so the Svix retry of this same delivery is processed, not skipped as a duplicate.
            $this->cache->forget($seenKey);

            throw $e;
        }

        return true;
    }

    /**
     * @param array<string, mixed> $event
     */
    private function process(array $event): void
    {
        if (! str_starts_with((string) ($event['type'] ?? ''), 'inbox.')) {
            return;
        }

        $this->mailbox->bust();

        if ($this->isOutbound($event)) {
            return;
        }

        // add() is atomic, so of a burst only the first mail reaches the staff query.
        if ($this->cache->add(self::NOTIFY_LOCK, 1, (int) config('qbazaar.mailbox.notify_lock_seconds'))) {
            $this->notifyStaff();
        }
    }

    /**
     * @param array<string, mixed> $event
     */
    private function isOutbound(array $event): bool
    {
        return data_get($event, 'data.email.direction') === 'outbound';
    }

    private function notifyStaff(): void
    {
        $staff = $this->staff->activeWithPermission('inbox.view');

        if ($staff->isEmpty()) {
            Log::warning('mailbox.new_message_nobody_to_alert');

            return;
        }

        Notification::send($staff, new NewMailboxMessageNotification);
    }
}
