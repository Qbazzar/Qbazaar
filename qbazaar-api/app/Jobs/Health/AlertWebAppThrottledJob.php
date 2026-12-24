<?php

declare(strict_types=1);

namespace App\Jobs\Health;

use App\Enums\QueueName;
use App\Services\Health\WebAppThrottleAlert;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Keeps the recipient lookup off the throttled request. */
class AlertWebAppThrottledJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public int $timeout = 30;

    public function __construct(
        public readonly int $limit,
        public readonly string $since,
    ) {
        $this->onQueue(QueueName::NOTIFICATIONS);
    }

    public function handle(WebAppThrottleAlert $alert): void
    {
        $alert->notifyStaff($this->limit, $this->since);
    }
}
