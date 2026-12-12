<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Home;

use App\Http\Controllers\Controller;
use App\Services\Ads\ViewerFavorites;
use App\Services\Catalog\HomeFeedCache;
use App\Services\Users\BlockedPairs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @group Home
 */
class HomeController extends Controller
{
    /**
     * GET /api/v1/home — every home-screen section in one response.
     *
     * The payload is the same for every visitor of a language, so it is
     * served whole from {@see HomeFeedCache}, which the catalog warmer
     * refreshes every couple of minutes. The viewer's favourite flags are
     * laid over the cached cards of both rails with one lookup.
     *
     * @unauthenticated
     */
    public function __invoke(Request $request, HomeFeedCache $homeFeed, ViewerFavorites $favorites, BlockedPairs $blocks): JsonResponse
    {
        $payload = $homeFeed->get();
        $viewer = $this->viewer($request);

        // The cached page is the same for everyone: a viewer's blocked pairs are taken out after it is read.
        $rails = $favorites->overlayLists($viewer, [
            'recommended' => $blocks->withoutBlockedSellers($viewer, $payload['recommended']),
            'best_selling' => $blocks->withoutBlockedSellers($viewer, $payload['best_selling']),
        ]);
        $hidden = $blocks->hiddenFrom($viewer);
        $sellers = array_values(array_filter($payload['featured_sellers'], static fn (array $seller): bool => ! in_array($seller['id'] ?? null, $hidden, true)));

        return response()->json(array_replace($payload, $rails, ['featured_sellers' => $sellers]));
    }
}
