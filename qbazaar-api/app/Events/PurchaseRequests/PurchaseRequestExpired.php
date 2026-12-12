<?php

declare(strict_types=1);

namespace App\Events\PurchaseRequests;

/**
 * The seller did not answer in time, so the platform closed the request.
 */
class PurchaseRequestExpired extends PurchaseRequestEvent
{
    public function broadcastAs(): string
    {
        return 'purchase_request.expired';
    }
}
