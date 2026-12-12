<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Orders;

use App\Models\Order;
use App\Models\Review;
use App\Models\User;
use App\Services\Orders\OrderDisputeWindow;
use App\Services\Reviews\ReviewEligibilityService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An order as either participant sees it. Amounts are decimal strings in
 * `currency`. The commission is the seller's business with the platform,
 * so only the seller sees it.
 *
 * The buyer's review is shown to both sides. Lists eager-load it
 * (OrderQueries); a single order loads it here when it is missing.
 *
 * @mixin Order
 */
class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->resource->loadMissing('review');
        $viewer = $request->user();
        $viewer = $viewer instanceof User ? $viewer : null;
        $viewerRole = $this->viewerRole($viewer);

        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'source' => $this->source->value,
            'source_id' => $this->source_id,
            'ad' => [
                'id' => $this->ad_id,
                'title' => $this->ad_title,
            ],
            'buyer_id' => $this->buyer_id,
            'seller_id' => $this->seller_id,
            'viewer_role' => $viewerRole,
            'currency' => $this->currency,
            'unit_price' => $this->unit_price,
            'quantity' => $this->quantity,
            'shipping_fee' => $this->shipping_fee,
            'total' => $this->total,
            'payment_method' => $this->payment_method->value,
            'fulfillment' => $this->fulfillment?->value,
            'delivery_address' => $this->delivery_address,
            'commission' => $viewerRole === 'seller' ? [
                'rate' => $this->commission_rate,
                'amount' => $this->commission_amount,
            ] : null,
            'cancellation_reason' => $this->cancellation_reason,
            'created_at' => $this->created_at->toIso8601String(),
            'awaiting_handover_at' => $this->awaiting_handover_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'disputed_at' => $this->disputed_at?->toIso8601String(),
            'handed_over_at' => $this->handed_over_at?->toIso8601String(),
            'completed_by' => $this->completed_by === null ? null : $this->actorRole($this->completed_by),
            'buyer_received_at' => $this->buyer_received_at?->toIso8601String(),
            'report_problem_until' => $viewerRole === 'buyer'
                ? app(OrderDisputeWindow::class)->closesAt($this->resource)?->toIso8601String()
                : null,
            'dispute' => $this->disputed_at === null ? null : [
                'reason' => $this->dispute_reason,
                'resolution' => $this->dispute_resolution?->value,
                'resolution_note' => $this->dispute_resolution_note,
                'resolved_at' => $this->dispute_resolved_at?->toIso8601String(),
            ],
            'review' => $this->reviewSummary($this->resource->review),
            'can_review' => $viewer !== null
                && app(ReviewEligibilityService::class)->canReview($viewer, $this->resource),
        ];
    }

    /**
     * @return array{id: string, rating: int, comment: string|null, created_at: string}|null
     */
    private function reviewSummary(?Review $review): ?array
    {
        return $review === null ? null : [
            'id' => $review->id,
            'rating' => $review->rating,
            'comment' => $review->comment,
            'created_at' => $review->created_at->toIso8601String(),
        ];
    }

    private function actorRole(string $userId): string
    {
        return match ($userId) {
            $this->buyer_id => 'buyer',
            $this->seller_id => 'seller',
            default => 'platform',
        };
    }

    private function viewerRole(?User $user): ?string
    {
        if ($user === null) {
            return null;
        }

        return match ($user->id) {
            $this->buyer_id => 'buyer',
            $this->seller_id => 'seller',
            default => null,
        };
    }
}
