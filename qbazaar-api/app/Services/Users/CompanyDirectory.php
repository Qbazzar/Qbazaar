<?php

declare(strict_types=1);

namespace App\Services\Users;

use App\Data\Users\CompanyDirectoryFilters;
use App\Enums\AccountType;
use App\Enums\UserStatus;
use App\Models\Ad;
use App\Models\User;
use App\Services\Business\FeaturedCompanies;
use App\Services\Catalog\CategoryHierarchy;
use App\Services\Catalog\LocationHierarchy;
use Illuminate\Contracts\Pagination\LengthAwarePaginator as LengthAwarePaginatorContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;

/**
 * Active business accounts: the companies staff feature first, in their
 * order, then the rest most followed first.
 *
 * Without a filter the featured block (capped, read on
 * business_profiles_featured_idx) is laid in front of the main list, which
 * keeps running on users_directory_idx without a join; pages are cut across
 * both as if they were one list. A search matches the business name or the
 * account name; a category or a place keeps the companies with an active ad
 * there (one EXISTS probe per company on the ads' (user_id, status, column)
 * indexes). Filtered, the featured matches come first within that already
 * narrow set.
 */
class CompanyDirectory
{
    public function __construct(
        private readonly FeaturedCompanies $featured,
        private readonly CategoryHierarchy $categories,
        private readonly LocationHierarchy $locations,
    ) {}

    /**
     * @param list<string> $hiddenIds companies the viewer is paired with by a block
     * @return LengthAwarePaginatorContract<int, User>
     */
    public function search(CompanyDirectoryFilters $filters, array $hiddenIds = []): LengthAwarePaginatorContract
    {
        $perPage = (int) config('qbazaar.social.companies_per_page');

        if (! $filters->isEmpty()) {
            return $this->matching($filters, $perPage, $hiddenIds);
        }

        return $this->featuredFirst($perPage, $hiddenIds);
    }

    /**
     * @param list<string> $hiddenIds
     * @return LengthAwarePaginatorContract<int, User>
     */
    private function featuredFirst(int $perPage, array $hiddenIds): LengthAwarePaginatorContract
    {
        $page = Paginator::resolveCurrentPage();
        $offset = ($page - 1) * $perPage;

        $featured = $this->featured->listed()->reject(static fn (User $company): bool => in_array($company->id, $hiddenIds, true));
        $lead = $featured->slice($offset, $perPage)->values();

        $rest = $this->listedQuery($hiddenIds)->whereNotIn('users.id', $featured->modelKeys());
        $restTotal = $rest->toBase()->getCountForPagination();
        $restLimit = $perPage - $lead->count();

        $rows = $restLimit > 0
            ? $rest->orderByDesc('users.followers_count')
                ->orderByDesc('users.id')
                ->offset(max(0, $offset - $featured->count()))
                ->limit($restLimit)
                ->get()
            : new Collection;

        /** @var Collection<int, User> $items */
        $items = $lead->concat($rows);
        $this->loadCardRelations($items);

        return new LengthAwarePaginator($items, $featured->count() + $restTotal, $perPage, $page, [
            'path' => Paginator::resolveCurrentPath(),
            'pageName' => 'page',
        ]);
    }

    /**
     * @param list<string> $hiddenIds
     * @return LengthAwarePaginatorContract<int, User>
     */
    private function matching(CompanyDirectoryFilters $filters, int $perPage, array $hiddenIds): LengthAwarePaginatorContract
    {
        $page = $this->listedQuery($hiddenIds)
            ->leftJoin('business_profiles', 'business_profiles.user_id', '=', 'users.id')
            ->when($filters->term !== null && $filters->term !== '', fn (Builder $query) => $this->matchName($query, (string) $filters->term))
            ->when($filters->filtersAds(), fn (Builder $query) => $this->withAdIn($query, $filters))
            ->orderByRaw('CASE WHEN business_profiles.featured_position IS NULL THEN 1 ELSE 0 END')
            ->orderBy('business_profiles.featured_position')
            ->orderByDesc('users.followers_count')
            ->orderByDesc('users.id')
            ->paginate($perPage);

        /** @var Collection<int, User> $items */
        $items = $page->getCollection();
        $this->loadCardRelations($items);

        return $page;
    }

    /**
     * @param Builder<User> $query
     * @return Builder<User>
     */
    private function matchName(Builder $query, string $term): Builder
    {
        $like = '%' . addcslashes($term, '\\%_') . '%';

        return $query->where(static fn (Builder $match) => $match
            ->where('business_profiles.business_name', 'like', $like)
            ->orWhere('users.full_name', 'like', $like));
    }

    /**
     * Companies with one active ad in the category and the place (each with what is under it).
     *
     * @param Builder<User> $query
     * @return Builder<User>
     */
    private function withAdIn(Builder $query, CompanyDirectoryFilters $filters): Builder
    {
        return $query->whereHas('ads', function (Builder $ads) use ($filters): void {
            /** @var Builder<Ad> $ads */
            $ads->active();

            if ($filters->categoryId !== null) {
                $ads->whereIn('category_id', $this->categories->descendantsOf($filters->categoryId));
            }

            if ($filters->locationId !== null) {
                $ads->whereIn('location_id', $this->locations->descendantsOf($filters->locationId));
            }
        });
    }

    /**
     * @param list<string> $hiddenIds
     * @return Builder<User>
     */
    private function listedQuery(array $hiddenIds = []): Builder
    {
        return User::query()
            ->select('users.*')
            ->when($hiddenIds !== [], static fn (Builder $query) => $query->whereNotIn('users.id', $hiddenIds))
            ->where('users.account_type', AccountType::BUSINESS->value)
            ->where('users.status', UserStatus::ACTIVE->value);
    }

    /**
     * @param Collection<int, User> $companies
     */
    private function loadCardRelations(Collection $companies): void
    {
        $companies->load([
            'businessProfile',
            'avatarMedia',
            'media' => static fn ($media) => $media->where('collection_name', User::BUSINESS_COVER_COLLECTION),
        ]);
    }
}
