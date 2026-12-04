<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Data\Catalog\AdFeedFilters;
use App\Models\Ad;
use App\Models\User;
use App\Services\Search\AdListingFilters;
use App\Services\Search\AdListingSort;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * A seller's active ads for their public page, sorted and filtered the way
 * the catalog does it ({@see AdListingFilters}, {@see AdListingSort}), so a
 * filter means the same thing on the seller page as in the catalog.
 *
 * Every query starts on the seller's (user_id, status) index range; the
 * sorts and filters have their own (user_id, status, column) indexes. The
 * unfiltered total is the seller's stored active-ads counter; a filtered one
 * is counted on that same narrow range.
 */
class ListSellerAdsAction
{
    private const int PER_PAGE = 20;

    private const array RELATIONS = ['category', 'location', 'primaryImage'];

    public function __construct(
        private readonly AdListingFilters $listingFilters,
        private readonly AdListingSort $listingSort,
    ) {}

    /**
     * @return LengthAwarePaginator<int, Ad>
     */
    public function handle(User $seller, AdFeedFilters $filters): LengthAwarePaginator
    {
        $query = $this->listingFilters->apply(
            Ad::query()->forUser($seller)->active()->with(self::RELATIONS),
            $filters,
        );

        $this->listingSort->apply($query, $filters->sort);

        // A null total lets the paginator COUNT the filtered rows.
        return $query->paginate(self::PER_PAGE, total: $filters->narrows() ? null : $seller->active_ads_count);
    }
}
