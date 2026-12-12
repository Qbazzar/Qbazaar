<?php

declare(strict_types=1);

namespace App\Jobs\PurchaseRequests;

use App\Enums\PlatformSetting;
use App\Enums\PurchaseRequestStatus;
use App\Enums\QueueName;
use App\Models\PurchaseRequest;
use App\Services\Settings\SettingsService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Hourly sweep for purchase requests the seller never answered within the
 * admin-set number of days. It only reads ids and queues
 * {@see ExpireStalePurchaseRequestsBatchJob} per `qbazaar.sweeps.batch_size`
 * requests; unique while queued or running so runs never overlap.
 */
class ExpireStalePurchaseRequestsJob implements ShouldBeUnique, ShouldQueue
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
        $cutoff = now()->subDays($settings->integer(PlatformSetting::PURCHASE_REQUEST_EXPIRY_DAYS));

        PurchaseRequest::query()
            ->where('status', PurchaseRequestStatus::PENDING->value)
            ->where('created_at', '<=', $cutoff)
            ->select('id')
            ->chunkById((int) config('qbazaar.sweeps.batch_size'), function (Collection $requests) use ($cutoff): void {
                /** @var list<string> $ids */
                $ids = $requests->modelKeys();
                ExpireStalePurchaseRequestsBatchJob::dispatch($ids, $cutoff->toIso8601String());
            });
    }
}
