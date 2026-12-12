<?php

declare(strict_types=1);

namespace App\Jobs\Orders;

use App\Enums\OrderStatus;
use App\Enums\PlatformSetting;
use App\Enums\QueueName;
use App\Models\Order;
use App\Services\Settings\SettingsService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Hourly sweep for orders still waiting for checkout or the handover after
 * the admin-set number of days. They hold the ad, so they are cancelled with
 * the reason "expired" and both sides are told. Reads ids only and queues
 * {@see CancelStaleOrdersBatchJob} per `qbazaar.sweeps.batch_size` orders.
 */
class CancelStaleOrdersJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public int $timeout = 60;

    public int $uniqueFor = 3600;

    public function __construct()
    {
        $this->onQueue(QueueName::LOW);
    }

    public function handle(SettingsService $settings): void
    {
        $cutoff = now()->subDays($settings->integer(PlatformSetting::ORDER_STALE_EXPIRY_DAYS));

        Order::query()
            ->whereIn('status', [OrderStatus::CREATED->value, OrderStatus::AWAITING_HANDOVER->value])
            ->where('created_at', '<=', $cutoff)
            ->select('id')
            ->chunkById((int) config('qbazaar.sweeps.batch_size'), function (Collection $orders) use ($cutoff): void {
                /** @var list<string> $ids */
                $ids = $orders->modelKeys();
                CancelStaleOrdersBatchJob::dispatch($ids, $cutoff->toIso8601String());
            });
    }
}
