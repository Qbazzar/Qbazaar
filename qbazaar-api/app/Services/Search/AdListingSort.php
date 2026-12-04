<?php

declare(strict_types=1);

namespace App\Services\Search;

use App\Enums\AdSort;
use App\Models\Ad;
use Illuminate\Database\Eloquent\Builder;

/**
 * The order of a public ad list: the catalog feed and a seller's page.
 */
final class AdListingSort
{
    /**
     * The id tie-breaker keeps pages stable when many ads share a price or
     * view count, and matches the primary key InnoDB appends to every
     * (status, column) index, so the sort is still read off the index.
     *
     * @param Builder<Ad> $query
     * @return Builder<Ad>
     */
    public function apply(Builder $query, AdSort $sort): Builder
    {
        return match ($sort) {
            AdSort::PRICE_ASC => $query->orderBy('price')->orderBy('id'),
            AdSort::PRICE_DESC => $query->orderByDesc('price')->orderByDesc('id'),
            AdSort::OLDEST => $query->orderBy('published_at')->orderBy('id'),
            AdSort::MOST_VIEWED => $query->orderByDesc('views_count')->orderedForFeed()->orderByDesc('id'),
            AdSort::LATEST, AdSort::DISTANCE => $query->orderedForFeed()->orderByDesc('id'),
        };
    }
}
