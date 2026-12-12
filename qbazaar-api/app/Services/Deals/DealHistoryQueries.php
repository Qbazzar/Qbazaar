<?php

declare(strict_types=1);

namespace App\Services\Deals;

use App\Enums\DealSubject;
use App\Models\DealStatusChange;
use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Reads of the deal status history. An order's timeline is its own moves
 * plus those of the offer or purchase request it grew out of, so one list
 * tells the whole story from "request sent" to "completed".
 */
class DealHistoryQueries
{
    private const int LIMIT = 100;

    /**
     * @return Collection<int, DealStatusChange>
     */
    public function forOrder(Order $order): Collection
    {
        return DealStatusChange::query()
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $own) => $own
                    ->where('subject_type', DealSubject::ORDER->value)
                    ->where('subject_id', $order->id))
                ->orWhere(fn (Builder $source) => $source
                    ->where('subject_type', $order->source->value)
                    ->where('subject_id', $order->source_id)))
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit(self::LIMIT)
            ->get();
    }
}
