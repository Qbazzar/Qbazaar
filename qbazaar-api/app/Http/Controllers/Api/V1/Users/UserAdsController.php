<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Users;

use App\Actions\Users\ListSellerAdsAction;
use App\Enums\UserStatus;
use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Users\ListUserAdsRequest;
use App\Http\Resources\Api\V1\Ads\AdSummaryResource;
use App\Models\User;
use App\Services\Ads\ViewerFavorites;
use App\Services\Users\BlockedPairs;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * @group Users
 */
class UserAdsController extends Controller
{
    /**
     * Public, paginated list of a user's active ads.
     *
     * Restricted to ACTIVE ads via the model scope, so drafts, pending, sold
     * and expired listings never leak on a public profile. Latest published
     * first unless `sort` says otherwise; the seller page's filters (keyword,
     * price range, category, place) narrow it. Without a filter the page
     * total is the seller's stored active-ads counter rather than a COUNT.
     *
     * @unauthenticated
     *
     * @throws DomainException
     */
    public function __invoke(ListUserAdsRequest $request, User $user, ListSellerAdsAction $listAds, ViewerFavorites $favorites, BlockedPairs $blocks): AnonymousResourceCollection
    {
        $viewer = $this->viewer($request);

        if ($user->status !== UserStatus::ACTIVE || $blocks->hides($viewer, $user->id)) {
            throw new DomainException(ErrorCode::USER_NOT_FOUND);
        }

        $paginator = $listAds->handle($user, $request->filters());

        $favorites->mark($viewer, $paginator->items());

        return AdSummaryResource::collection($paginator);
    }
}
