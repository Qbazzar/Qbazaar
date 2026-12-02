<?php

declare(strict_types=1);

use App\Actions\Reviews\CreateReviewAction;
use App\Enums\DisputeResolution;
use App\Enums\OrderStatus;
use App\Events\Orders\OrderReviewed;
use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Models\Order;
use App\Models\Review;
use App\Models\User;
use App\Services\Orders\OrderTransitionService;
use App\Services\Reviews\ReviewEligibilityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesAds;
use Tests\Concerns\PlacesOrders;

uses(RefreshDatabase::class, CreatesAds::class, PlacesOrders::class);

/**
 * POST /orders/{id}/reviews: the buyer of a completed order rates the
 * seller once, and the order carries the review to both sides.
 */
beforeEach(function (): void {
    $this->seedReferenceData();
    Notification::fake();

    $this->seller = User::factory()->create();
    $this->buyer = User::factory()->create();

    // A cash order completes when the seller confirms the handover.
    $this->order = $this->orderAwaitingHandover($this->seller, $this->buyer);
    $this->actingAs($this->seller, 'sanctum')
        ->postJson('/api/v1/orders/' . $this->order->id . '/confirm-handover')
        ->assertOk()
        ->assertJsonPath('data.status', OrderStatus::COMPLETED->value);
    $this->order->refresh();
});

function reviewOrderAs(User $user, Order $order, array $body = ['rating' => 4])
{
    return test()->actingAs($user, 'sanctum')->postJson('/api/v1/orders/' . $order->id . '/reviews', $body);
}

function completedOrderOnSameAd(Order $order): Order
{
    return Order::factory()->status(OrderStatus::COMPLETED)->create([
        'ad_id' => $order->ad_id,
        'buyer_id' => $order->buyer_id,
        'seller_id' => $order->seller_id,
    ]);
}

it('lets the buyer of a completed cash order rate the seller and answers with the order', function (): void {
    Event::fake([OrderReviewed::class]);

    reviewOrderAs($this->buyer, $this->order, ['rating' => 4, 'comment' => '  Smooth handover  '])
        ->assertCreated()
        ->assertJsonPath('data.id', $this->order->id)
        ->assertJsonPath('data.review.rating', 4)
        ->assertJsonPath('data.review.comment', 'Smooth handover')
        ->assertJsonPath('data.can_review', false);

    $review = Review::query()->sole();

    expect($review->order_id)->toBe($this->order->id)
        ->and($review->ad_id)->toBe($this->order->ad_id)
        ->and($review->seller_id)->toBe($this->seller->id)
        ->and($review->reviewer_id)->toBe($this->buyer->id);

    $seller = $this->seller->fresh();
    expect($seller->rating_count)->toBe(1)
        ->and($seller->rating_sum)->toBe(4)
        ->and($seller->rating_avg)->toBe('4.00');

    Event::assertDispatched(OrderReviewed::class, fn (OrderReviewed $event): bool => $event->order->is($this->order) && $event->review->is($review));
});

it('stores a blank comment as no comment', function (): void {
    reviewOrderAs($this->buyer, $this->order, ['rating' => 5, 'comment' => '   '])
        ->assertCreated()
        ->assertJsonPath('data.review.comment', null);
});

it('refuses an order that is not completed', function (OrderStatus $status): void {
    $order = Order::factory()->status($status)->create([
        'ad_id' => $this->order->ad_id,
        'buyer_id' => $this->buyer->id,
        'seller_id' => $this->seller->id,
    ]);

    reviewOrderAs($this->buyer, $order)
        ->assertForbidden()
        ->assertJsonPath('error.code', ErrorCode::REVIEW_NOT_ELIGIBLE->value);

    expect(Review::query()->count())->toBe(0);
})->with([OrderStatus::CREATED, OrderStatus::AWAITING_HANDOVER, OrderStatus::DISPUTED, OrderStatus::CANCELLED]);

it('blocks a disputed order until a ruling completes it, and for good after a refund', function (DisputeResolution $ruling, int $status): void {
    $transitions = app(OrderTransitionService::class);
    $transitions->dispute($this->order, $this->buyer->id, 'The screen was cracked on arrival.');

    reviewOrderAs($this->buyer, $this->order)->assertForbidden();

    $transitions->resolveDispute($this->order, $ruling, User::factory()->create(), 'Checked the photos from both sides.');

    reviewOrderAs($this->buyer, $this->order)->assertStatus($status);
})->with([
    'refunded' => [DisputeResolution::CANCELLED, 403],
    'completed' => [DisputeResolution::COMPLETED, 201],
]);

it('refuses an order whose ad was permanently deleted', function (): void {
    $this->order->forceFill(['ad_id' => null])->save();

    reviewOrderAs($this->buyer, $this->order)
        ->assertForbidden()
        ->assertJsonPath('error.code', ErrorCode::REVIEW_NOT_ELIGIBLE->value);
});

it('refuses the seller on their own sale', function (): void {
    reviewOrderAs($this->seller, $this->order)
        ->assertStatus(422)
        ->assertJsonPath('error.code', ErrorCode::REVIEW_OWN_AD->value);
});

it('hides the order from a stranger', function (): void {
    reviewOrderAs(User::factory()->create(), $this->order)
        ->assertNotFound()
        ->assertJsonPath('error.code', ErrorCode::ORDER_NOT_FOUND->value);

    $this->actingAs($this->buyer, 'sanctum')
        ->postJson('/api/v1/orders/' . strtolower((string) Str::ulid()) . '/reviews', ['rating' => 5])
        ->assertNotFound()
        ->assertJsonPath('error.code', ErrorCode::ORDER_NOT_FOUND->value);
});

it('refuses a guest', function (): void {
    // beforeEach signed the seller in to confirm the handover.
    app('auth')->forgetGuards();

    $this->postJson('/api/v1/orders/' . $this->order->id . '/reviews', ['rating' => 5])->assertUnauthorized();
});

it('takes one review per order', function (): void {
    reviewOrderAs($this->buyer, $this->order, ['rating' => 5])->assertCreated();

    reviewOrderAs($this->buyer, $this->order, ['rating' => 1])
        ->assertStatus(422)
        ->assertJsonPath('error.code', ErrorCode::REVIEW_ALREADY_EXISTS->value);

    expect(Review::query()->count())->toBe(1)
        ->and($this->seller->fresh()->rating_avg)->toBe('5.00');
});

it('replays a retried submit with the same idempotency key', function (): void {
    $key = '01HZY7Q4C9V3N8B2K6M5T1R0WZ';
    $headers = ['X-Idempotency-Key' => $key];

    $this->actingAs($this->buyer, 'sanctum')->postJson('/api/v1/orders/' . $this->order->id . '/reviews', ['rating' => 3], $headers)->assertCreated();
    $this->actingAs($this->buyer, 'sanctum')->postJson('/api/v1/orders/' . $this->order->id . '/reviews', ['rating' => 3], $headers)
        ->assertCreated()
        ->assertHeader('X-Idempotent-Replay', 'true');

    expect(Review::query()->count())->toBe(1);
});

it('maps a concurrent duplicate insert to REVIEW_002, never a 500', function (): void {
    app(CreateReviewAction::class)->execute($this->buyer, $this->order, 5, null);

    // Skips the pre-check, as a request racing the first one would.
    $racingRequest = new CreateReviewAction(new class extends ReviewEligibilityService
    {
        public function ensureCanReview(User $reviewer, Order $order): void {}
    });

    $errorCode = null;
    try {
        $racingRequest->execute($this->buyer, Order::query()->findOrFail($this->order->id), 1, null);
    } catch (DomainException $exception) {
        $errorCode = $exception->errorCode;
    }

    expect($errorCode)->toBe(ErrorCode::REVIEW_ALREADY_EXISTS)
        ->and(Review::query()->count())->toBe(1)
        ->and($this->seller->fresh()->rating_count)->toBe(1);
});

it('validates the rating and the comment', function (array $body, string $field): void {
    reviewOrderAs($this->buyer, $this->order, $body)
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'VALIDATION_FAILED')
        ->assertJsonValidationErrors([$field], 'error.details');

    expect(Review::query()->count())->toBe(0);
})->with([
    'no rating' => [['comment' => 'Fine'], 'rating'],
    'rating 0' => [['rating' => 0], 'rating'],
    'rating 6' => [['rating' => 6], 'rating'],
    'rating not a number' => [['rating' => 'x'], 'rating'],
    'comment too long' => [['rating' => 5, 'comment' => str_repeat('a', 1001)], 'comment'],
]);

it('lets a buyer with two completed orders on one ad rate each', function (): void {
    $second = completedOrderOnSameAd($this->order);

    reviewOrderAs($this->buyer, $this->order, ['rating' => 5])->assertCreated();
    reviewOrderAs($this->buyer, $second, ['rating' => 2])->assertCreated();

    $seller = $this->seller->fresh();
    expect(Review::query()->count())->toBe(2)
        ->and($seller->rating_count)->toBe(2)
        ->and($seller->rating_sum)->toBe(7)
        ->and($seller->rating_avg)->toBe('3.50');
});

it('offers the review to the buyer only, and shows it to both sides once written', function (): void {
    $this->actingAs($this->buyer, 'sanctum')->getJson('/api/v1/orders/' . $this->order->id)
        ->assertOk()
        ->assertJsonPath('data.review', null)
        ->assertJsonPath('data.can_review', true);

    $this->actingAs($this->seller, 'sanctum')->getJson('/api/v1/orders/' . $this->order->id)
        ->assertOk()
        ->assertJsonPath('data.review', null)
        ->assertJsonPath('data.can_review', false);

    reviewOrderAs($this->buyer, $this->order, ['rating' => 5, 'comment' => 'Great seller'])->assertCreated();

    foreach ([$this->buyer, $this->seller] as $participant) {
        $this->actingAs($participant, 'sanctum')->getJson('/api/v1/orders/' . $this->order->id)
            ->assertOk()
            ->assertJsonPath('data.review.rating', 5)
            ->assertJsonPath('data.review.comment', 'Great seller')
            ->assertJsonPath('data.can_review', false);
    }
});

it('does not offer the review on an order that is not completed', function (): void {
    $pending = $this->placeOrder($this->seller, $this->buyer);

    $this->actingAs($this->buyer, 'sanctum')->getJson('/api/v1/orders/' . $pending->id)
        ->assertOk()
        ->assertJsonPath('data.can_review', false);
});

it('lists orders with their reviews in a constant number of queries', function (): void {
    $listQueries = function (): int {
        $this->actingAs($this->buyer, 'sanctum')->getJson('/api/v1/account/orders')->assertOk();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->buyer, 'sanctum')->getJson('/api/v1/account/orders')
            ->assertOk()
            ->assertJsonPath('data.0.review.rating', 4);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    app(CreateReviewAction::class)->execute($this->buyer, $this->order, 4, null);
    $withOneOrder = $listQueries();

    foreach (range(1, 5) as $i) {
        $this->travel(1)->minutes();
        $order = completedOrderOnSameAd($this->order);
        app(CreateReviewAction::class)->execute($this->buyer, $order, 4, null);
    }
    completedOrderOnSameAd($this->order)->forceFill(['created_at' => now()->subYear()])->save();

    expect($listQueries())->toBe($withOneOrder);

    $this->actingAs($this->buyer, 'sanctum')->getJson('/api/v1/account/orders')
        ->assertOk()
        ->assertJsonCount(7, 'data')
        ->assertJsonPath('data.6.review', null)
        ->assertJsonPath('data.6.can_review', true);
});
