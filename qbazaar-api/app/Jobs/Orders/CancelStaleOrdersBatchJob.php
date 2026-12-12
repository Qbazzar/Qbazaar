<?php

declare(strict_types=1);

namespace App\Jobs\Orders;

use App\Enums\QueueName;
use App\Models\Order;
use App\Services\Orders\OrderTransitionService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;

/**
 * Cancels one batch of stale orders queued by {@see CancelStaleOrdersJob}.
 * Each cancel re-checks the status under the order's lock, so an order the
 * seller confirmed in the meantime is left alone and a retry does nothing.
 */
class CancelStaleOrdersBatchJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60, 300];

    public int $timeout = 60;

    /**
     * @param list<string> $orderIds
     */
    public function __construct(public readonly array $orderIds, public readonly string $cutoff)
    {
        $this->onQueue(QueueName::LOW);
    }

    public function handle(OrderTransitionService $transitions): void
    {
        $cutoff = Carbon::parse($this->cutoff);

        Order::query()->whereKey($this->orderIds)->get()
            ->each(fn (Order $order) => $transitions->cancelIfStale($order, $cutoff));
    }
}
