<?php

declare(strict_types=1);

use App\Models\Ad;
use App\Models\Review;
use App\Models\User;
use App\Services\Search\AdSearchCriteria;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

use Tests\Concerns\CreatesAds;

uses(RefreshDatabase::class, CreatesAds::class);

beforeEach(function (): void {
    config(['scout.driver' => null]);
    $this->seedReferenceData();
    Cache::flush();

    $this->alice = User::factory()->create();
    $this->bob = User::factory()->create();
    $this->carol = User::factory()->create();

    $this->aliceAd = Ad::factory()->active()->create(['user_id' => $this->alice->id, 'featured' => true]);
    $this->bobAd = Ad::factory()->active()->create(['user_id' => $this->bob->id, 'featured' => true, 'category_id' => $this->aliceAd->category_id]);
    $this->carolAd = Ad::factory()->active()->create(['user_id' => $this->carol->id, 'featured' => true, 'category_id' => $this->aliceAd->category_id]);
});

/** Signs in as the given user for the next requests; null means a guest. */
function viewingAs(?User $user): void
{
    app('auth')->forgetGuards();

    if ($user !== null) {
        Sanctum::actingAs($user, ['*']);
    }
}

function blocks(User $blocker, User $blocked): void
{
    viewingAs($blocker);
    postJson("/api/v1/users/{$blocked->id}/block")->assertOk();
}

/** @return list<string> */
function listedIds(string $uri, string $path = 'data'): array
{
    return collect(getJson($uri)->assertOk()->json($path))->pluck('id')->all();
}

it('hides each user\'s profile from the other once one of them blocks, in both directions', function (): void {
    blocks($this->alice, $this->bob);

    viewingAs($this->alice);
    getJson("/api/v1/users/{$this->bob->id}/public-profile")->assertNotFound()->assertJsonPath('error.code', 'USER_001');
    viewingAs($this->bob);
    getJson("/api/v1/users/{$this->alice->id}/public-profile")->assertNotFound()->assertJsonPath('error.code', 'USER_001');
    viewingAs($this->carol);
    getJson("/api/v1/users/{$this->alice->id}/public-profile")->assertOk();
    getJson("/api/v1/users/{$this->bob->id}/public-profile")->assertOk();
});

it('hides the seller page of the other user for both sides of a block', function (): void {
    blocks($this->alice, $this->bob);

    viewingAs($this->bob);
    getJson("/api/v1/users/{$this->alice->id}/ads")->assertNotFound();
    viewingAs($this->alice);
    getJson("/api/v1/users/{$this->bob->id}/ads")->assertNotFound();
    viewingAs($this->carol);
    expect(listedIds("/api/v1/users/{$this->bob->id}/ads"))->toBe([$this->bobAd->id]);
});

it('answers "ad not available" on the ad page and its similar ads for both sides of a block', function (): void {
    blocks($this->alice, $this->bob);

    viewingAs($this->bob);
    getJson("/api/v1/ads/{$this->aliceAd->id}")->assertNotFound()->assertJsonPath('error.code', 'AD_001');
    getJson("/api/v1/ads/{$this->aliceAd->id}/similar")->assertNotFound();
    viewingAs($this->alice);
    getJson("/api/v1/ads/{$this->bobAd->id}")->assertNotFound();
    viewingAs($this->carol);
    getJson("/api/v1/ads/{$this->bobAd->id}")->assertOk();
});

it('keeps the blocked user\'s ads out of the feed, search, featured, similar and home for the blocker and the blocked', function (string $surface): void {
    $uris = [
        'feed' => '/api/v1/ads',
        'search' => '/api/v1/search',
        'featured' => '/api/v1/ads/featured',
        'similar' => "/api/v1/ads/{$this->carolAd->id}/similar",
    ];

    blocks($this->alice, $this->bob);

    viewingAs($this->alice);
    $forAlice = listedIds($uris[$surface]);
    viewingAs($this->bob);
    $forBob = listedIds($uris[$surface]);
    viewingAs($this->carol);
    $forCarol = listedIds($uris[$surface]);

    expect($forAlice)->not->toContain($this->bobAd->id)
        ->and($forBob)->not->toContain($this->aliceAd->id)
        ->and($forAlice)->toContain($surface === 'similar' ? $this->aliceAd->id : $this->carolAd->id)
        ->and($forCarol)->toContain($this->bobAd->id);
})->with(['feed', 'search', 'featured', 'similar']);

it('keeps the blocked pair out of each other\'s home sections without touching other visitors', function (): void {
    viewingAs(null);
    $guest = collect(getJson('/api/v1/home')->assertOk()->json('data.best_selling'))->pluck('id')
        ->merge(collect(getJson('/api/v1/home')->json('data.recommended'))->pluck('id'));
    expect($guest)->toContain($this->bobAd->id);

    blocks($this->alice, $this->bob);

    viewingAs($this->alice);
    $forAlice = collect(getJson('/api/v1/home')->assertOk()->json('data.best_selling'))->pluck('id')
        ->merge(collect(getJson('/api/v1/home')->json('data.recommended'))->pluck('id'));
    viewingAs($this->bob);
    $forBob = collect(getJson('/api/v1/home')->assertOk()->json('data.best_selling'))->pluck('id')
        ->merge(collect(getJson('/api/v1/home')->json('data.recommended'))->pluck('id'));
    viewingAs($this->carol);
    $forCarol = collect(getJson('/api/v1/home')->assertOk()->json('data.best_selling'))->pluck('id')
        ->merge(collect(getJson('/api/v1/home')->json('data.recommended'))->pluck('id'));

    expect($forAlice)->not->toContain($this->bobAd->id)
        ->and($forBob)->not->toContain($this->aliceAd->id)
        ->and($forCarol)->toContain($this->bobAd->id);
});

it('does not hide anything from guests', function (): void {
    blocks($this->alice, $this->bob);

    viewingAs(null);
    expect(listedIds('/api/v1/ads'))->toContain($this->aliceAd->id, $this->bobAd->id);
    getJson("/api/v1/users/{$this->bob->id}/public-profile")->assertOk();
});

it('brings everything back when the block is lifted', function (): void {
    blocks($this->alice, $this->bob);

    viewingAs($this->bob);
    getJson("/api/v1/ads/{$this->aliceAd->id}")->assertNotFound();

    viewingAs($this->alice);
    deleteJson("/api/v1/users/{$this->bob->id}/block")->assertNoContent();

    viewingAs($this->bob);
    getJson("/api/v1/ads/{$this->aliceAd->id}")->assertOk();
    getJson("/api/v1/users/{$this->alice->id}/public-profile")->assertOk();
    expect(listedIds('/api/v1/ads'))->toContain($this->aliceAd->id);
    viewingAs($this->alice);
    expect(listedIds('/api/v1/search'))->toContain($this->bobAd->id);
});

it('still shows a user their own ads and profile', function (): void {
    blocks($this->alice, $this->bob);

    viewingAs($this->alice);
    getJson("/api/v1/ads/{$this->aliceAd->id}")->assertOk();
    getJson("/api/v1/users/{$this->alice->id}/public-profile")->assertOk();
});

it('applies the block to the search filter sent to the engine', function (): void {
    $filter = app(AdSearchCriteria::class)->filter(['exclude_seller_ids' => ['seller-a', 'seller-b']]);

    expect($filter)->toContain('user_id != "seller-a"')->toContain('user_id != "seller-b"');
});

it('shows both users the change at once after a block and after an unblock, even when their lists were already cached', function (): void {
    foreach ([$this->alice, $this->bob] as $viewer) {
        viewingAs($viewer);
        $other = $viewer->is($this->alice) ? $this->bob : $this->alice;
        getJson("/api/v1/users/{$other->id}/public-profile")->assertOk();
    }

    blocks($this->alice, $this->bob);

    foreach ([[$this->alice, $this->bob], [$this->bob, $this->alice]] as [$viewer, $other]) {
        viewingAs($viewer);
        getJson("/api/v1/users/{$other->id}/public-profile")->assertNotFound();
    }

    viewingAs($this->alice);
    deleteJson("/api/v1/users/{$this->bob->id}/block")->assertNoContent();

    foreach ([[$this->alice, $this->bob], [$this->bob, $this->alice]] as [$viewer, $other]) {
        viewingAs($viewer);
        getJson("/api/v1/users/{$other->id}/public-profile")->assertOk();
    }
});

it('keeps favourites of a blocked seller out of the list without deleting them, and still lets the user remove one', function (): void {
    viewingAs($this->alice);
    putJson("/api/v1/ads/{$this->bobAd->id}/favorite")->assertOk();
    putJson("/api/v1/ads/{$this->carolAd->id}/favorite")->assertOk();

    blocks($this->bob, $this->alice);

    viewingAs($this->alice);
    expect(listedIds('/api/v1/account/favorites'))->toBe([$this->carolAd->id])
        ->and(getJson('/api/v1/account/favorites')->json('meta.total'))->toBe(1);
    postJson("/api/v1/ads/{$this->bobAd->id}/view")->assertNotFound()->assertJsonPath('error.code', 'AD_001');
    deleteJson("/api/v1/ads/{$this->bobAd->id}/favorite")->assertOk();

    viewingAs($this->bob);
    putJson("/api/v1/ads/{$this->aliceAd->id}/favorite")->assertNotFound()->assertJsonPath('error.code', 'AD_001');
    postJson("/api/v1/ads/{$this->aliceAd->id}/favorite")->assertNotFound();
});

it('brings a hidden favourite back after the unblock', function (): void {
    viewingAs($this->alice);
    putJson("/api/v1/ads/{$this->bobAd->id}/favorite")->assertOk();
    blocks($this->alice, $this->bob);
    expect(listedIds('/api/v1/account/favorites'))->toBe([]);

    deleteJson("/api/v1/users/{$this->bob->id}/block")->assertNoContent();

    expect(listedIds('/api/v1/account/favorites'))->toBe([$this->bobAd->id]);
});

function reviewOf(User $seller, User $reviewer): void
{
    Review::query()->create([
        'ad_id' => Ad::factory()->active()->create(['user_id' => $seller->id])->id,
        'seller_id' => $seller->id,
        'reviewer_id' => $reviewer->id,
        'rating' => 5,
    ]);
}

it('answers not found on the reviews of a seller paired with the viewer by a block', function (): void {
    reviewOf($this->bob, $this->carol);
    blocks($this->alice, $this->bob);

    viewingAs($this->alice);
    getJson("/api/v1/users/{$this->bob->id}/reviews")->assertNotFound();
    viewingAs($this->bob);
    getJson("/api/v1/users/{$this->alice->id}/reviews")->assertNotFound();
    viewingAs(null);
    getJson("/api/v1/users/{$this->bob->id}/reviews")->assertOk();
});

it('leaves reviews written by a blocked person out of a seller\'s reviews', function (): void {
    reviewOf($this->carol, $this->bob);
    reviewOf($this->carol, $this->alice);
    blocks($this->alice, $this->bob);

    viewingAs($this->alice);
    expect(collect(getJson("/api/v1/users/{$this->carol->id}/reviews")->assertOk()->json('data'))->count())->toBe(1);
    viewingAs(null);
    expect(collect(getJson("/api/v1/users/{$this->carol->id}/reviews")->assertOk()->json('data'))->count())->toBe(2);
});
