<?php

declare(strict_types=1);

namespace App\Events\Orders;

use App\Models\Order;
use App\Models\Review;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * The buyer reviewed the seller of a completed order. Dispatched after the commit.
 */
class OrderReviewed
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Order $order,
        public readonly Review $review,
    ) {}
}
