<?php

declare(strict_types=1);

namespace App\Jobs\PurchaseRequests;

use App\Enums\PurchaseRequestStatus;
use App\Enums\QueueName;
use App\Models\PurchaseRequest;
use App\Services\PurchaseRequests\PurchaseRequestTransitionService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;

/**
 * Expires one batch of requests queued by {@see ExpireStalePurchaseRequestsJob}.
 * Each one goes through the locked transition, which re-checks status and
 * age, so a retry or a duplicate batch is harmless.
 */
class ExpireStalePurchaseRequestsBatchJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60, 300];

    public int $timeout = 60;

    /**
     * @param list<string> $requestIds
     */
    public function __construct(public readonly array $requestIds, public readonly string $cutoff)
    {
        $this->onQueue(QueueName::LOW);
    }

    public function handle(PurchaseRequestTransitionService $transitions): void
    {
        $cutoff = Carbon::parse($this->cutoff);

        PurchaseRequest::query()
            ->whereKey($this->requestIds)
            ->where('status', PurchaseRequestStatus::PENDING->value)
            ->get()
            ->each(fn (PurchaseRequest $request) => $transitions->expireIfDue($request, $cutoff));
    }
}
