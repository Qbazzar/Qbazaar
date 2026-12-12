<?php

declare(strict_types=1);

namespace App\Actions\Ads;

use App\Data\Catalog\AdFeedFilters;
use App\Models\Ad;
use App\Services\Catalog\CategoryAdCounts;
use App\Services\Catalog\LocationAdCounts;
use App\Services\Search\AdListingFilters;
use App\Services\Search\AdListingSort;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Facades\Cache;

/**
 * The public ad feed (`GET /ads`) and the "fetch these ads" lookup
 * (`GET /ads?ids=`), both limited to publicly listed ads.
 */
class ListPublicAdsAction
{
    private const PER_PAGE = 20;

    private const RELATIONS = ['category', 'location', 'primaryImage'];

    public function __construct(
        private readonly AdListingFilters $listingFilters,
        private readonly AdListingSort $listingSort,
        private readonly CategoryAdCounts $categoryCounts,
        private readonly LocationAdCounts $locationCounts,
    ) {}

    /**
     * @return LengthAwarePaginator<int, Ad>
     */
    public function feed(AdFeedFilters $filters, int $perPage = self::PER_PAGE, ?int $page = null): LengthAwarePaginator
    {
        $query = $this->listingFilters->apply(Ad::query()->publiclyListed()->with(self::RELATIONS), $filters);

        $total = fn (): int => $this->total($query, $filters);

        $this->listingSort->apply($query, $filters->sort);

        return $query->paginate($perPage, page: $page, total: $total)->withQueryString();
    }

    /**
     * Ads in the order the caller listed them; ids that are unknown or no
     * longer public are skipped rather than failing the whole lookup.
     *
     * @param list<string> $ids
     * @param list<string> $excludeSellerIds sellers the viewer is paired with by a block
     * @return LengthAwarePaginator<int, Ad>
     */
    public function byIds(array $ids, array $excludeSellerIds = []): LengthAwarePaginator
    {
        $position = array_flip($ids);

        $ads = Ad::query()
            ->publiclyListed()
            ->whereKey($ids)
            ->when($excludeSellerIds !== [], fn ($query) => $query->whereNotIn('user_id', $excludeSellerIds))
            ->with(self::RELATIONS)
            ->get()
            ->sortBy(fn (Ad $ad): int => $position[$ad->id])
            ->values();

        return new Paginator(
            items: $ads,
            total: $ads->count(),
            perPage: max(1, count($ids)),
            currentPage: 1,
            options: ['path' => Paginator::resolveCurrentPath()],
        );
    }

    /**
     * The page total without a COUNT per request. The common filters (none,
     * one category, one place) read the counters the catalog warmer keeps;
     * other combinations count once and share the result per filter set for
     * a short while. The sort does not change the total and is not in the key.
     *
     * @param Builder<Ad> $query
     */
    private function total(Builder $query, AdFeedFilters $filters): int
    {
        if ($filters->priceMin === null && $filters->priceMax === null && ! $filters->hasDetailFiltersBesidesBlocks()) {
            $warmed = match (true) {
                $filters->categoryId === null && $filters->locationId === null => $this->withoutHidden(
                    array_sum(array_column($this->categoryCounts->all(), 'own_count')),
                    $filters->excludeSellerIds,
                ),
                $filters->locationId === null => $this->categoryCounts->for((string) $filters->categoryId)['ads_count'],
                $filters->categoryId === null => $this->locationCounts->for((string) $filters->locationId)['ads_count'],
                default => null,
            };

            // With blocks the counters of one category or place cannot be corrected by one count; those count fresh.
            if ($filters->excludeSellerIds !== [] && ($filters->categoryId !== null || $filters->locationId !== null)) {
                $warmed = null;
            }

            // paginate() skips loading a page whose total is zero, so a zero
            // that may predate a first listing is checked by counting.
            if ($warmed !== null && $warmed > 0) {
                return $warmed;
            }
        }

        return $this->countedTotal($query, $filters);
    }

    /**
     * The warmed total of every listed ad, less the listed ads of the sellers hidden from this viewer:
     * one count on the (user_id, status, seller_active, deleted_at, published_at) index.
     *
     * @param list<string> $hiddenSellerIds
     */
    private function withoutHidden(int $warmed, array $hiddenSellerIds): int
    {
        if ($hiddenSellerIds === []) {
            return $warmed;
        }

        $hidden = Ad::query()->publiclyListed()->whereIn('user_id', $hiddenSellerIds)->count();

        return max(0, $warmed - $hidden);
    }

    /**
     * @param Builder<Ad> $query
     */
    private function countedTotal(Builder $query, AdFeedFilters $filters): int
    {
        $fresh = (int) config('qbazaar.ads.feed_total_cache_seconds');
        $key = 'ads.feed.total.v2.' . $filters->fingerprint();

        $count = fn (): int => $query->toBase()->getCountForPagination();
        $shared = (int) Cache::flexible($key, [$fresh, $fresh * 5], $count);

        // A shared zero is recounted: it is cheap on an empty index range and
        // keeps a first listing from hiding behind an empty page.
        return $shared > 0 ? $shared : $count();
    }
}
