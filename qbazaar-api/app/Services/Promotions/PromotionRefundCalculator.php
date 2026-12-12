<?php

declare(strict_types=1);

namespace App\Services\Promotions;

use App\Enums\PromotionRefundMode;
use App\Models\AdPromotion;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonInterface;

/**
 * What a cancelled promotion gives back. Pro rata is the unused share of the
 * term, rounded down to the smallest unit (0.01) so the platform never pays
 * out more than was earned back; it is never negative and never above the
 * price. A promotion that has not started yet, or that was refunded already,
 * is treated at its edges: full price, or nothing.
 */
final class PromotionRefundCalculator
{
    public function amount(AdPromotion $promotion, PromotionRefundMode $mode, ?CarbonInterface $at = null): string
    {
        if ($promotion->refunded_at !== null) {
            return Money::ZERO;
        }

        $price = Money::of($promotion->price);

        if ($mode === PromotionRefundMode::FULL || $this->notStarted($promotion, $at ?? now())) {
            return $price;
        }

        return $this->unusedShare($promotion, $price, $at ?? now());
    }

    private function notStarted(AdPromotion $promotion, CarbonInterface $at): bool
    {
        return $promotion->starts_at === null || $promotion->starts_at->greaterThanOrEqualTo($at);
    }

    private function unusedShare(AdPromotion $promotion, string $price, CarbonInterface $at): string
    {
        $starts = $promotion->starts_at;
        $ends = $promotion->ends_at;

        if ($starts === null || $ends === null) {
            return Money::ZERO;
        }

        $total = $starts->diffInSeconds($ends, false);
        $remaining = $at->diffInSeconds($ends, false);

        if ($total <= 0 || $remaining <= 0) {
            return Money::ZERO;
        }

        $share = BigDecimal::of($price)->multipliedBy((int) $remaining)->dividedBy((int) $total, Money::SCALE, RoundingMode::DOWN);

        return Money::of($share->isGreaterThan($price) ? $price : $share);
    }
}
