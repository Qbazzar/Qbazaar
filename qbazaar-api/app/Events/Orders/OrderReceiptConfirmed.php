<?php

declare(strict_types=1);

namespace App\Events\Orders;

use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * The buyer confirmed they received a handed-over cash order. Dispatched after the commit.
 */
class OrderReceiptConfirmed
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly Order $order) {}
}
