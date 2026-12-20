<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reviews;

use App\Actions\Reviews\CreateReviewAction;
use App\Enums\UserStatus;
use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Reviews\CreateReviewRequest;
use App\Http\Resources\Api\V1\Orders\OrderResource;
use App\Http\Resources\Api\V1\Reviews\ReviewResource;
use App\Models\Review;
use App\Models\User;
use App\Services\Orders\OrderQueries;
use App\Services\Users\BlockedPairs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Seller reviews. Who may review is decided by ReviewEligibilityService;
 * listing is public.
 *
 * @group Reviews
 */
class ReviewController extends Controller
{
    private const PER_PAGE = 15;

    /**
     * POST /api/v1/orders/{id}/reviews — the buyer of a completed order rates its seller, once.
     *
     * Answers with the order, whose `review` is now filled, like the other
     * order moves. A stranger gets ORDER_001 (404), as everywhere on orders.
     *
     * @authenticated
     *
     * @throws DomainException
     */
    public function store(CreateReviewRequest $request, string $id, CreateReviewAction $createReview, OrderQueries $orders): JsonResponse
    {
        /** @var User $reviewer */
        $reviewer = $request->user();

        $order = $orders->findForParticipant($id, $reviewer)
            ?? throw new DomainException(ErrorCode::ORDER_NOT_FOUND);

        $createReview->execute($reviewer, $order, $request->rating(), $request->comment());

        return response()->json(
            (new OrderResource($order))->resolve($request),
            SymfonyResponse::HTTP_CREATED,
        );
    }

    /**
     * GET /api/v1/users/{user}/reviews — a seller's reviews, newest first.
     *
     * Not found for a seller who is not active, or paired with the viewer by a block; reviews by such a person are left out.
     *
     * @unauthenticated
     */
    public function index(Request $request, BlockedPairs $blocks, string $userId): AnonymousResourceCollection
    {
        $viewer = $this->viewer($request);

        // Same rule as the profile: a seller who is not active has no public page.
        $status = User::query()->whereKey($userId)->value('status');

        if ($status !== UserStatus::ACTIVE || $blocks->hides($viewer, $userId)) {
            throw new DomainException(ErrorCode::USER_NOT_FOUND);
        }

        $hiddenReviewers = $blocks->hiddenFrom($viewer);

        // A review outlives a deleted ad or reviewer account, so both are
        // loaded with their soft-deleted rows. The id breaks ties between
        // reviews of the same second, so pages never overlap.
        $reviews = Review::query()
            ->where('seller_id', $userId)
            ->when($hiddenReviewers !== [], fn ($query) => $query->whereNotIn('reviewer_id', $hiddenReviewers))
            ->with([
                'reviewer' => fn ($query) => $query->withTrashed()->select(['id', 'full_name', 'avatar_url']),
                'reviewer.avatarMedia',
                'ad' => fn ($query) => $query->withTrashed()->select(['id', 'title']),
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        return ReviewResource::collection($reviews);
    }
}
