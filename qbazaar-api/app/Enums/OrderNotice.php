<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What an order participant is told about. Each case is a notification
 * category (`order.{value}`) and a key under `messages.order_notifications`.
 */
enum OrderNotice: string
{
    case CREATED = 'created';
    case AWAITING_HANDOVER = 'awaiting_handover';
    case HANDED_OVER = 'handed_over';
    case CANCELLED = 'cancelled';
    case CANCELLED_EXPIRED = 'cancelled_expired';
    case CANCELLED_AD_SOLD = 'cancelled_ad_sold';
    case RECEIPT_CONFIRMED = 'receipt_confirmed';
    case COMMISSION_DUE = 'commission_due';
    case DISPUTE_OPENED = 'dispute_opened';
    case DISPUTE_RESOLVED = 'dispute_resolved';
    case REVIEW_RECEIVED = 'review_received';

    public function category(): string
    {
        return 'order.' . $this->value;
    }

    public function icon(): string
    {
        return match ($this) {
            self::COMMISSION_DUE => 'wallet',
            self::DISPUTE_OPENED, self::DISPUTE_RESOLVED => 'shield-alert',
            self::CANCELLED, self::CANCELLED_EXPIRED, self::CANCELLED_AD_SOLD => 'circle-x',
            self::HANDED_OVER, self::RECEIPT_CONFIRMED => 'package-check',
            self::CREATED, self::AWAITING_HANDOVER => 'shopping-bag',
            self::REVIEW_RECEIVED => 'star',
        };
    }
}
