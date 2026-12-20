<?php

declare(strict_types=1);

use App\Enums\AdStatus;
use App\Enums\UserStatus;
use App\Models\Ad;
use App\Models\Review;
use App\Models\User;
use App\Services\Account\AccountEraser;
use Database\Seeders\CategorySeeder;
use Database\Seeders\LocationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

use function Pest\Laravel\getJson;
use function Pest\Laravel\seed;

uses(RefreshDatabase::class);

/**
 * The public review list and the seller's rating aggregate. Writing a
 * review through an order is covered by Orders/OrderReviewEndpointTest.
 */
beforeEach(function (): void {
    config(['scout.driver' => null]);
    seed([CategorySeeder::class, LocationSeeder::class]);
});

function activeAdOf(User $seller): Ad
{
    return Ad::factory()->create(['user_id' => $seller->id, 'status' => AdStatus::ACTIVE->value]);
}

/**
 * A review without an order, as every review written before BE-20.7 is.
 */
function legacyReview(User $seller, User $reviewer, int $rating, ?Ad $ad = null, ?string $comment = null): Review
{
    return Review::query()->create([
        'ad_id' => ($ad ?? activeAdOf($seller))->id,
        'seller_id' => $seller->id,
        'reviewer_id' => $reviewer->id,
        'rating' => $rating,
        'comment' => $comment,
    ]);
}

/**
 * @return array{string, int, int} rating_avg, rating_count, rating_sum
 */
function ratingOf(User $seller): array
{
    $fresh = User::query()->findOrFail($seller->id);

    return [(string) $fresh->rating_avg, $fresh->rating_count, $fresh->rating_sum];
}

it('lists reviews written before orders, newest first, and counts them', function (): void {
    $seller = User::factory()->create();
    $older = legacyReview($seller, User::factory()->create(), 2, comment: 'Late but fine');
    $older->forceFill(['created_at' => now()->subDay()])->save();
    $newer = legacyReview($seller, User::factory()->create(), 5);

    getJson("/api/v1/users/{$seller->id}/reviews")
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $newer->id)
        ->assertJsonPath('data.1.id', $older->id)
        ->assertJsonPath('data.1.comment', 'Late but fine');

    expect(ratingOf($seller))->toBe(['3.50', 2, 7]);
});

it('lists reviews whose ad and reviewer were soft-deleted, in a fixed number of queries', function (): void {
    $seller = User::factory()->create();
    $deletedBuyer = User::factory()->create();
    $deletedAd = activeAdOf($seller);
    legacyReview($seller, $deletedBuyer, 5, $deletedAd, 'Great');
    legacyReview($seller, User::factory()->create(), 3);

    $deletedAd->delete();
    $deletedBuyer->delete();

    DB::enableQueryLog();

    getJson("/api/v1/users/{$seller->id}/reviews")
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonFragment(['id' => $deletedAd->id, 'title' => $deletedAd->title])
        ->assertJsonFragment(['id' => $deletedBuyer->id, 'full_name' => $deletedBuyer->full_name]);

    // seller status + count + page + reviewers + their avatars + ads
    expect(DB::getQueryLog())->toHaveCount(6);
});

it('pages reviews written in the same second without overlap', function (): void {
    Carbon::setTestNow(now()->startOfSecond());
    $seller = User::factory()->create();
    $reviewer = User::factory()->create();
    $ad = activeAdOf($seller);
    $ids = collect(range(1, 16))->map(fn (): string => legacyReview($seller, $reviewer, 4, $ad)->id);

    $firstPage = (array) getJson("/api/v1/users/{$seller->id}/reviews?page=1")->assertOk()->json('data.*.id');
    $secondPage = (array) getJson("/api/v1/users/{$seller->id}/reviews?page=2")->assertOk()->json('data.*.id');

    expect($firstPage)->toHaveCount(15)
        ->and([...$firstPage, ...$secondPage])->toBe($ids->sortDesc()->values()->all());
});

it('keeps the seller aggregate exact over many reviews, as a full recount would', function (): void {
    $seller = User::factory()->create();
    $reviewer = User::factory()->create();
    $ad = activeAdOf($seller);

    // 101 ratings cycling 1..5: sum 301, average 2.980...
    foreach (range(0, 100) as $i) {
        legacyReview($seller, $reviewer, ($i % 5) + 1, $ad);
    }

    expect(ratingOf($seller))->toBe(['2.98', 101, 301]);

    Review::recalculate($seller->id);

    expect(ratingOf($seller))->toBe(['2.98', 101, 301]);
});

it('recounts the aggregate when a review is edited or removed', function (): void {
    $seller = User::factory()->create();
    $kept = legacyReview($seller, User::factory()->create(), 5);
    $edited = legacyReview($seller, User::factory()->create(), 1);

    $edited->update(['rating' => 2]);
    expect(ratingOf($seller))->toBe(['3.50', 2, 7]);

    $edited->delete();
    expect(ratingOf($seller))->toBe(['5.00', 1, 5]);

    $kept->delete();
    expect(ratingOf($seller))->toBe(['0.00', 0, 0]);
});

it('recounts the sellers a reviewer rated when the reviewer\'s account is erased', function (): void {
    $sellerA = User::factory()->create();
    $sellerB = User::factory()->create();
    $erased = User::factory()->create();
    legacyReview($sellerA, $erased, 1);
    legacyReview($sellerA, User::factory()->create(), 5);
    legacyReview($sellerB, $erased, 2);

    app(AccountEraser::class)->erase($erased);

    expect(ratingOf($sellerA))->toBe(['5.00', 1, 5])
        ->and(ratingOf($sellerB))->toBe(['0.00', 0, 0])
        ->and(Review::query()->where('reviewer_id', $erased->id)->exists())->toBeFalse();
});

// DDL commits the test transaction on MariaDB; CI rolls every migration back there instead.
it('backfills rating_sum from the existing reviews', function (): void {
    $migration = require database_path('migrations/2026_12_02_1_000002_add_rating_sum_to_users_table.php');
    $seller = User::factory()->create();
    $newcomer = User::factory()->create();
    legacyReview($seller, User::factory()->create(), 4);
    legacyReview($seller, User::factory()->create(), 3);

    $migration->down();
    $migration->up();

    expect(ratingOf($seller))->toBe(['3.50', 2, 7])
        ->and(ratingOf($newcomer))->toBe(['0.00', 0, 0]);
})->skip(fn (): bool => DB::getDriverName() !== 'sqlite', 'Runs on SQLite only.');

it('allows one review per order instead of one per reviewer and ad', function (): void {
    $indexes = collect(Schema::getIndexes('reviews'))->keyBy('name');

    expect($indexes->get('reviews_order_unique'))->toMatchArray(['columns' => ['order_id'], 'unique' => true])
        ->and($indexes->get('reviews_reviewer_idx'))->toMatchArray(['columns' => ['reviewer_id'], 'unique' => false])
        ->and($indexes->has('reviews_reviewer_id_ad_id_unique'))->toBeFalse();
});

it('hides the reviews of a seller who is not active, like the profile', function (UserStatus $status): void {
    $seller = User::factory()->create(['status' => $status->value]);
    legacyReview($seller, User::factory()->create(), 5);

    getJson("/api/v1/users/{$seller->id}/reviews")
        ->assertNotFound()
        ->assertJsonPath('error.code', 'USER_001');
})->with([
    'suspended' => [UserStatus::SUSPENDED],
    'deactivated' => [UserStatus::DEACTIVATED],
    'pending deletion' => [UserStatus::PENDING_DELETION],
]);

it('answers not found for a seller id that does not exist', function (): void {
    getJson('/api/v1/users/01HZZZZZZZZZZZZZZZZZZZZZZZ/reviews')->assertNotFound();
});
