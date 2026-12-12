<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\Location;
use App\Models\User;
use App\Services\Users\BlockedPairs;
use App\Services\Users\FollowGraph;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;

use Tests\Concerns\AssertsQueryBudgets;
use Tests\Concerns\BuildsBusyMarketplace;

uses(RefreshDatabase::class, AssertsQueryBudgets::class, BuildsBusyMarketplace::class);

/*
 * Query budgets of the public catalog, the N+1 guard. Each page carries 20
 * cards from eight sellers, four categories and three districts, three photos
 * each, for a signed-in viewer who saved some of them: one query per card,
 * seller or photo would overshoot a budget many times over.
 *
 * A budget that fails means a query was added to the endpoint. Fix the query
 * (eager load, withCount, a batched lookup); raise the budget only when the
 * new query is constant and wanted, and say why in the pull request.
 *
 * The signed-in viewer costs one more query on every page: the ids of the people
 * who blocked them or whom they blocked, one union query that is cached after the
 * first request (the test cache starts empty on each test).
 */

beforeEach(function (): void {
    // Facets are counted on every request, so the counts below are exact.
    config(['qbazaar.search.facets_cache_seconds' => 0]);
    $this->seedReferenceData();
    $this->sellers = $this->busyBusinesses(8, featured: 2);
    $this->ads = $this->listBusyAds($this->sellers, 24);
    $this->viewer = User::factory()->create();
    $this->favoriteEach($this->viewer, $this->ads->nth(3));
    Sanctum::actingAs($this->viewer, ['*']);
});

it('builds the home feed within budget and serves it warm from the cache', function (): void {
    $home = $this->assertQueryBudget(24, fn () => getJson('/api/v1/home')->assertOk());

    expect($home->json('data.recommended'))->not->toBeEmpty()
        ->and($home->json('data.best_selling'))->not->toBeEmpty()
        ->and($home->json('data.featured_sellers'))->not->toBeEmpty();

    // One favourites lookup flags the cards of both rails.
    $warm = $this->assertQueryBudget(1, fn () => getJson('/api/v1/home')->assertOk());
    $saved = $this->ads->nth(3)->pluck('id')->all();

    foreach (['recommended', 'best_selling'] as $rail) {
        foreach ($warm->json("data.{$rail}") as $card) {
            expect($card['is_favorited'])->toBe(in_array($card['id'], $saved, true));
        }
    }
});

it('lists the public feed within budget', function (): void {
    $this->assertQueryBudget(10, fn () => getJson('/api/v1/ads')->assertOk()->assertJsonCount(20, 'data'));
});

it('lists the feed for a viewer with a block within budget, with the total corrected by one count', function (): void {
    $everything = getJson('/api/v1/ads')->assertOk()->json('meta.total');
    $hidden = $this->ads->first()->user_id;
    $hiddenListed = $this->ads->where('user_id', $hidden)->count();
    DB::table('user_blocks')->insert(['blocker_id' => $this->viewer->id, 'blocked_id' => $hidden, 'created_at' => now()]);
    app(BlockedPairs::class)->forget($this->viewer->id, $hidden);

    $response = $this->assertQueryBudget(12, fn () => getJson('/api/v1/ads')->assertOk());

    $hiddenAdIds = $this->ads->where('user_id', $hidden)->pluck('id')->all();

    expect(array_intersect($hiddenAdIds, collect($response->json('data'))->pluck('id')->all()))->toBe([])
        ->and($response->json('meta.total'))->toBe(max(0, $everything - $hiddenListed));
});

it('lists the feed with the common filters within budget', function (): void {
    $query = http_build_query([
        'category_id' => Category::query()->where('slug', 'electronics')->value('id'),
        'location_id' => Location::query()->where('slug', 'doha')->value('id'),
        'price_min' => 100,
        'price_max' => 5000,
        'condition' => 'used',
        'sort' => 'price_asc',
    ]);

    $this->assertQueryBudget(11, fn () => getJson("/api/v1/ads?{$query}")->assertOk()->assertJsonCount(20, 'data'));
});

it('searches by keyword on the database within budget', function (): void {
    $this->assertQueryBudget(14, fn () => getJson('/api/v1/search?q=camera')->assertOk()->assertJsonCount(20, 'data'));
});

it('opens an ad with a full gallery within budget, then warm from the cache', function (): void {
    $ad = $this->ads->first();
    $this->attachImageRows($ad, 5);

    $detail = $this->assertQueryBudget(15, fn () => getJson("/api/v1/ads/{$ad->id}")->assertOk());

    expect($detail->json('data.images'))->toHaveCount(8);

    $this->assertQueryBudget(2, fn () => getJson("/api/v1/ads/{$ad->id}")->assertOk());
});

it('serves the category tree within budget, then warm from the cache', function (): void {
    $this->assertQueryBudget(4, fn () => getJson('/api/v1/categories/tree')->assertOk());
    $this->assertQueryBudget(0, fn () => getJson('/api/v1/categories/tree')->assertOk());
});

it('shows a business seller profile within budget', function (): void {
    $seller = $this->sellers->first();
    app(FollowGraph::class)->link($this->viewer, $seller);

    $this->assertQueryBudget(6, fn () => getJson("/api/v1/users/{$seller->id}/public-profile")->assertOk());
});

it('lists a seller ads within budget', function (): void {
    $seller = $this->sellers->first();
    $this->listBusyAds(collect([$seller]), 18);

    $this->assertQueryBudget(9, fn () => getJson("/api/v1/users/{$seller->id}/ads")->assertOk()->assertJsonCount(20, 'data'));
});

it('lists the companies directory within budget', function (): void {
    $companies = $this->sellers->concat($this->busyBusinesses(14));
    foreach ($companies->nth(4) as $company) {
        app(FollowGraph::class)->link($this->viewer, $company);
    }

    $this->assertQueryBudget(8, fn () => getJson('/api/v1/companies')->assertOk()->assertJsonCount(20, 'data'));
});
