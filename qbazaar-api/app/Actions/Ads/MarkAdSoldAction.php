<?php

declare(strict_types=1);

namespace App\Actions\Ads;

use App\Data\Ledger\LedgerActor;
use App\Enums\DealReason;
use App\Enums\OrderStatus;
use App\Models\Ad;
use App\Models\Order;
use App\Models\User;
use App\Services\Ads\AdLifecycleService;
use App\Services\Orders\OrderTransitionService;
use Illuminate\Support\Facades\DB;

/**
 * The seller marks their ad sold by hand. An order still waiting on the ad
 * (checkout or handover not done) can no longer happen, so it is cancelled
 * with the reason "ad sold" and its buyer is told; open offers and requests
 * are closed by the ad observers. A disputed order stays: an admin rules.
 */
class MarkAdSoldAction
{
    public function __construct(
        private readonly AdLifecycleService $lifecycle,
        private readonly OrderTransitionService $orders,
    ) {}

    public function __invoke(User $seller, Ad $ad): Ad
    {
        return DB::transaction(function () use ($seller, $ad): Ad {
            // The ad row first, like every purchase and accept action: a deal being
            // placed on this ad waits here and then finds it sold.
            $locked = Ad::withTrashed()->whereKey($ad->getKey())->lockForUpdate()->firstOrFail();

            Order::query()
                ->where('ad_id', $locked->id)
                ->whereIn('status', [OrderStatus::CREATED->value, OrderStatus::AWAITING_HANDOVER->value])
                ->get()
                ->each(fn (Order $order) => $this->orders->cancel(
                    $order,
                    LedgerActor::user($seller),
                    $seller->id,
                    DealReason::AD_SOLD->value,
                ));

            return $this->lifecycle->markSold($locked);
        });
    }
}
