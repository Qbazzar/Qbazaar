<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Search;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Search\SearchRequest;
use App\Http\Resources\Api\V1\Ads\AdSearchPage;
use App\Services\Search\AdSearchService;
use App\Services\Users\BlockedPairs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Sprint 6 — Meilisearch-powered ad discovery.
 *
 * Two endpoints are exposed publicly:
 *   - GET /search             — paginated keyword + filter search with facets
 *   - GET /search/suggestions — title prefix suggestions for the search bar
 *
 * Both return the canonical `{success, data, meta?, ...}` envelope via the
 * ApiResponseWrapper middleware. The controller itself stays HTTP-thin and
 * defers all engine interaction to {@see AdSearchService}.
 *
 * @group Search
 */
class SearchController extends Controller
{
    private const SUGGESTION_TTL = 300; // 5 minutes

    public function __construct(
        private readonly AdSearchService $search,
        private readonly BlockedPairs $blocks,
    ) {}

    /**
     * GET /api/v1/search — paginated search results + facet aggregations.
     *
     * @unauthenticated
     */
    public function index(SearchRequest $request, AdSearchPage $page): JsonResponse
    {
        /** @var array<string, mixed> $params */
        $params = $request->validated();

        $result = $this->search->search([...$params, ...$this->blocks->searchExclusion($this->viewer($request))]);

        // The wrapper leaves a payload with a `success` key as is, so the
        // sibling `facets` block survives (it would drop keys other than data + meta).
        return response()->json([...$page->render($request, $result), 'facets' => $result['facets']]);
    }

    /**
     * GET /api/v1/search/suggestions — prefix-match titles.
     *
     * Cached by lower-cased query for 5 minutes so the search bar's
     * keystroke-by-keystroke calls don't hammer Meilisearch on every
     * character.
     *
     * Signed-in viewers with blocks skip the shared cache.
     *
     * @unauthenticated
     */
    public function suggestions(Request $request): JsonResponse
    {
        $query = (string) $request->query('q', '');
        $query = trim($query);

        if ($query === '') {
            return response()->json([]);
        }

        // Cap at 100 chars defensively — a 1000-char "suggestions" probe is
        // never legitimate and would just hit Meili pointlessly.
        $query = mb_substr($query, 0, 100);

        // A viewer with blocks gets their own answer: the shared cache holds titles of the sellers they must not see.
        $hidden = $this->blocks->hiddenFrom($this->viewer($request));
        if ($hidden !== []) {
            return response()->json($this->search->suggest($query, $hidden));
        }

        $cacheKey = 'search.suggestions:' . sha1(mb_strtolower($query));

        /** @var list<string> $suggestions */
        $suggestions = Cache::remember(
            $cacheKey,
            self::SUGGESTION_TTL,
            fn (): array => $this->search->suggest($query),
        );

        return response()->json($suggestions);
    }
}
