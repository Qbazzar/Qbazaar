<?php

declare(strict_types=1);

namespace App\Services\Seo;

use App\Enums\AccountType;
use App\Enums\UserStatus;
use App\Models\Ad;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * The public pages the web lists in its sitemaps: every publicly listed ad
 * and every active business account, as an id and the time it last changed.
 *
 * Each chunk is one sitemap file. Crawlers read them a few times a day at
 * most, so a chunk is built once per cache period and served stale while it
 * is rebuilt: the database sees one indexed query pair per chunk per period,
 * however often the sitemaps are fetched.
 *
 * Ads run oldest published first on ads_status_seller_published_idx, so a
 * new ad lands in the last chunk and the earlier ones stay mostly the same.
 *
 * Chunks are offset pages, each cached on its own clock, not one snapshot:
 * when an ad leaves the list (sold, expired, removed) between two chunk
 * rebuilds, the rows after it shift back one place, so an entry at a chunk
 * edge can be missing from both files or listed in two until the later chunk
 * is rebuilt, a cache period or two. A sitemap is a crawl hint, so that is
 * accepted: keyset paging would name each chunk file by its first key, which
 * the sitemap index cannot know without reading every row first.
 *
 * @phpstan-type SitemapEntry array{id: string, updated_at: string}
 * @phpstan-type SitemapChunk array{data: array<int, SitemapEntry>, meta: array{current_page: int, last_page: int, per_page: int, total: int}}
 */
class SitemapEntries
{
    /** @return SitemapChunk */
    public function ads(int $page): array
    {
        return $this->remember('ads', $page, fn (): array => $this->chunk(
            Ad::query()->publiclyListed()->orderBy('published_at')->orderBy('id'),
            $page,
        ));
    }

    /** @return SitemapChunk */
    public function companies(int $page): array
    {
        return $this->remember('companies', $page, fn (): array => $this->chunk(
            User::query()
                ->where('account_type', AccountType::BUSINESS->value)
                ->where('status', UserStatus::ACTIVE->value)
                ->orderBy('id'),
            $page,
        ));
    }

    /**
     * @param callable(): SitemapChunk $build
     * @return SitemapChunk
     */
    private function remember(string $kind, int $page, callable $build): array
    {
        $fresh = (int) config('qbazaar.sitemap.cache_seconds');

        return Cache::flexible("seo.sitemap.{$kind}.{$page}", [$fresh, $fresh * 2], $build);
    }

    /**
     * @param Builder<Ad>|Builder<User> $query
     * @return SitemapChunk
     */
    private function chunk(Builder $query, int $page): array
    {
        $perPage = (int) config('qbazaar.sitemap.chunk_size');
        $total = (clone $query)->count();

        $entries = $query
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get(['id', 'updated_at'])
            ->map(static fn (Ad|User $row): array => [
                'id' => $row->id,
                'updated_at' => $row->updated_at->toIso8601String(),
            ])
            ->values()
            ->all();

        return [
            'data' => $entries,
            'meta' => [
                'current_page' => $page,
                'last_page' => max(1, (int) ceil($total / $perPage)),
                'per_page' => $perPage,
                'total' => $total,
            ],
        ];
    }
}
