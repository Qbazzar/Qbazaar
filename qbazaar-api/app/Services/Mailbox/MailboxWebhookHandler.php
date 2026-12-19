<?php

declare(strict_types=1);

namespace App\Services\Mailbox;

use App\Models\User;
use App\Notifications\Admin\NewMailboxMessageNotification;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\Notification;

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
    ) {}

    /**
     * Returns false for a delivery already handled (Svix retries on timeouts).
     *
     * @param array<string, mixed> $event
     */
    public function handle(string $deliveryId, array $event): bool
    {
        if (! $this->cache->add(self::SEEN_PREFIX . $deliveryId, 1, 3600)) {
            return false;
        }

        if (! str_starts_with((string) ($event['type'] ?? ''), 'inbox.')) {
            return true;
        }

        $this->mailbox->bust();

        if ($this->isOutbound($event)) {
            return true;
        }

        // add() is atomic, so of a burst only the first mail reaches the staff query.
        if ($this->cache->add(self::NOTIFY_LOCK, 1, (int) config('qbazaar.mailbox.notify_lock_seconds'))) {
            $this->notifyStaff();
        }

        return true;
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
        $staff = User::permission('inbox.view')->get();

        Notification::send($staff, new NewMailboxMessageNotification);
    }
}
