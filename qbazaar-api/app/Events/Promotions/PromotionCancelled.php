<?php

declare(strict_types=1);

namespace App\Events\Promotions;

use App\Models\AdPromotion;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * An admin cancelled a promotion, refunding it to the wallet when it was already paid. Dispatched after the commit.
 */
class PromotionCancelled
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly AdPromotion $promotion) {}
}
