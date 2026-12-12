<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Why the platform (not a person) closed a request, offer or order. Stored
 * as the status history reason, and as the order's cancellation reason, so
 * clients translate the key and fall back to the raw text for a user's own.
 */
enum DealReason: string
{
    case EXPIRED = 'expired';
    case AD_SOLD = 'ad_sold';
    case AD_UNAVAILABLE = 'ad_unavailable';
    case ANOTHER_DEAL_ACCEPTED = 'another_deal_accepted';
}
