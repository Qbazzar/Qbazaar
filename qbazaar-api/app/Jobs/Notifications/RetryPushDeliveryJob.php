<?php

declare(strict_types=1);

namespace App\Jobs\Notifications;

use App\Enums\QueueName;
use App\Services\Push\PushDispatcher;
use App\Services\Push\PushMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Re-sends one push to the devices a transient provider error (429, 5xx,
 * timeout) missed — only those, so the devices that got it are not pushed
 * twice. PushDispatcher queues the next attempt with a longer delay
 * (PushDispatcher::RETRY_DELAYS) until the devices answer or it gives up.
 */
class RetryPushDeliveryJob implements ShouldQueue
{
    use Queueable;

    /** Attempts are counted by the dispatcher; a crash (DB down) gets a couple more. */
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public int $timeout = 30;

    /**
     * @param list<string> $deviceTokenIds
     */
    public function __construct(
        public readonly string $userId,
        public readonly array $deviceTokenIds,
        public readonly PushMessage $message,
        public readonly int $attempt,
    ) {
        $this->onQueue(QueueName::NOTIFICATIONS);
    }

    public function handle(PushDispatcher $dispatcher): void
    {
        $dispatcher->retry($this->userId, $this->deviceTokenIds, $this->message, $this->attempt);
    }
}
