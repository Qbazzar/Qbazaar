<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Seo;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Seo\SitemapPageRequest;
use App\Services\Seo\SitemapEntries;
use Illuminate\Http\JsonResponse;

/**
 * @group Sitemaps
 */
class SitemapController extends Controller
{
    public function __construct(
        private readonly SitemapEntries $entries,
    ) {}

    /**
     * GET /api/v1/sitemap/ads — one chunk of the publicly listed ads.
     *
     * @unauthenticated
     */
    public function ads(SitemapPageRequest $request): JsonResponse
    {
        return response()->json($this->entries->ads($request->page()));
    }

    /**
     * GET /api/v1/sitemap/companies — one chunk of the active business accounts.
     *
     * @unauthenticated
     */
    public function companies(SitemapPageRequest $request): JsonResponse
    {
        return response()->json($this->entries->companies($request->page()));
    }
}
