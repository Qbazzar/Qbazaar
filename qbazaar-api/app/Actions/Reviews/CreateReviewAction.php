<?php

declare(strict_types=1);

namespace App\Actions\Reviews;

use App\Events\Orders\OrderReviewed;
use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Models\Order;
use App\Models\Review;
use App\Models\User;
use App\Services\Reviews\ReviewEligibilityService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * The buyer of a completed order rates its seller. The review and the
 * seller's rating aggregate commit together; the seller is told after.
 */
class CreateReviewAction
{
    public function __construct(
        private readonly ReviewEligibilityService $eligibility,
    ) {}

    /**
     * @throws DomainException
     */
    public function execute(User $reviewer, Order $order, int $rating, ?string $comment): Review
    {
        $this->eligibility->ensureCanReview($reviewer, $order);

        try {
            $review = DB::transaction(fn (): Review => Review::query()->create([
                'order_id' => $order->id,
                'ad_id' => $order->ad_id,
                'seller_id' => $order->seller_id,
                'reviewer_id' => $reviewer->id,
                'rating' => $rating,
                'comment' => $comment,
            ]));
        } catch (UniqueConstraintViolationException) {
            // A double submit that passed the eligibility check concurrently.
            throw new DomainException(ErrorCode::REVIEW_ALREADY_EXISTS);
        }

        $order->setRelation('review', $review);

        OrderReviewed::dispatch($order, $review);

        return $review;
    }
}
