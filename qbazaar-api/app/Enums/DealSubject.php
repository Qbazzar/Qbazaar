<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a row of the deal status history is about.
 */
enum DealSubject: string
{
    case PURCHASE_REQUEST = 'purchase_request';
    case OFFER = 'offer';
    case ORDER = 'order';
}
