<?php

declare(strict_types=1);

namespace App\Services\Reviews;

use App\Enums\OrderStatus;
use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Models\Order;
use App\Models\User;

/**
 * The buyer of a completed order may review its seller, once per order.
 * Completed is the one final state of every payment method: a cash order
 * at the handover, an escrow order at receipt or the automatic release.
 * A disputed order can be reviewed again only once a ruling completes it.
 */
class ReviewEligibilityService
{
    /**
     * @throws DomainException
     */
    public function ensureCanReview(User $reviewer, Order $order): void
    {
        if ($order->seller_id === $reviewer->id) {
            throw new DomainException(ErrorCode::REVIEW_OWN_AD);
        }

        if (! $this->isReviewableBy($reviewer, $order)) {
            throw new DomainException(ErrorCode::REVIEW_NOT_ELIGIBLE);
        }

        if ($this->isReviewed($order)) {
            throw new DomainException(ErrorCode::REVIEW_ALREADY_EXISTS);
        }
    }

    /**
     * The same rules without throwing, so the order screen offers the
     * review exactly when the endpoint would accept it.
     */
    public function canReview(User $reviewer, Order $order): bool
    {
        return $this->isReviewableBy($reviewer, $order) && ! $this->isReviewed($order);
    }

    private function isReviewableBy(User $reviewer, Order $order): bool
    {
        // A permanently deleted ad or seller account leaves nothing to rate.
        return $order->buyer_id === $reviewer->id
            && $order->status === OrderStatus::COMPLETED
            && $order->seller_id !== null
            && $order->ad_id !== null;
    }

    private function isReviewed(Order $order): bool
    {
        return $order->relationLoaded('review')
            ? $order->review !== null
            : $order->review()->exists();
    }
}
