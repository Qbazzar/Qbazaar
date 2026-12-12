<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * How much of an active promotion's price goes back to the seller when it is
 * cancelled: the unused share of its term (the default), or everything when
 * the mistake was ours.
 */
enum PromotionRefundMode: string
{
    case PRO_RATA = 'pro_rata';
    case FULL = 'full';
}
