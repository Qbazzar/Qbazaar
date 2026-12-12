<?php

declare(strict_types=1);

use App\Enums\AdStatus;
use App\Enums\OfferStatus;
use App\Enums\PurchaseRequestStatus;
use App\Models\Ad;
use App\Models\Conversation;
use App\Models\DeviceToken;
use App\Models\Offer;
use App\Models\PurchaseRequest;
use App\Models\User;
use App\Notifications\Messaging\OfferPushNotification;
use App\Notifications\PurchaseRequests\PurchaseRequestInboxNotification;
use App\Services\Ads\AdLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

use Tests\Concerns\CreatesAds;

uses(RefreshDatabase::class, CreatesAds::class);

beforeEach(function (): void {
    config(['scout.driver' => null]);
    $this->seedReferenceData();
    $this->seller = User::factory()->phoneVerified()->create(['language' => 'en']);
    $this->buyer = User::factory()->phoneVerified()->create(['language' => 'en']);
    $this->ad = $this->makeAd($this->seller, [
        'status' => AdStatus::ACTIVE->value,
        'published_at' => now()->subDay(),
        'expires_at' => now()->addDays(20),
        'price' => 500,
    ]);
    $this->conversation = Conversation::query()->create([
        'ad_id' => $this->ad->id,
        'buyer_id' => $this->buyer->id,
        'seller_id' => $this->seller->id,
    ]);
    $this->offer = Offer::factory()->pending()->create([
        'conversation_id' => $this->conversation->id,
        'ad_id' => $this->ad->id,
        'buyer_id' => $this->buyer->id,
        'seller_id' => $this->seller->id,
        'amount' => 400,
    ]);
    $this->request = PurchaseRequest::factory()->create([
        'conversation_id' => $this->conversation->id,
        'ad_id' => $this->ad->id,
        'buyer_id' => $this->buyer->id,
        'seller_id' => $this->seller->id,
    ]);

    // The push channel is only selected with a device token and a credentials file.
    DeviceToken::factory()->create(['user_id' => $this->buyer->id]);
    $this->credentialsPath = (string) tempnam(sys_get_temp_dir(), 'fcm');
    file_put_contents($this->credentialsPath, '{}');
    config()->set('firebase.projects.app.credentials', $this->credentialsPath);

    Notification::fake();
});

afterEach(function (): void {
    @unlink($this->credentialsPath);
});

/**
 * Moves the ad out of sale the way each real path does it.
 */
function leaveSale(string $how): void
{
    $ad = test()->ad;
    $lifecycle = app(AdLifecycleService::class);

    match ($how) {
        'sold' => postJson("/api/v1/ads/{$ad->id}/mark-sold")->assertOk(),
        'expired' => $lifecycle->expire($ad),
        'blocked' => $lifecycle->block($ad),
        'deleted' => deleteJson("/api/v1/ads/{$ad->id}")->assertNoContent(),
    };
}

it('closes open offers and purchase requests and tells the buyer when the ad leaves sale', function (string $how): void {
    Sanctum::actingAs($this->seller, ['*']);

    leaveSale($how);

    expect($this->offer->fresh()->status)->toBe(OfferStatus::EXPIRED)
        ->and($this->request->fresh()->status)->toBe(PurchaseRequestStatus::CANCELLED);
    Notification::assertSentTo($this->buyer, OfferPushNotification::class, fn ($n): bool => $n->category === 'offer.expired');
    Notification::assertSentTo($this->buyer, PurchaseRequestInboxNotification::class);
})->with(['sold', 'expired', 'blocked', 'deleted']);

it('keeps offers and requests while the ad only goes back to review', function (): void {
    app(AdLifecycleService::class)->submitForReview($this->ad);

    expect($this->offer->fresh()->status)->toBe(OfferStatus::PENDING)
        ->and($this->request->fresh()->status)->toBe(PurchaseRequestStatus::PENDING);
});

it('takes the ad out of the search index once it leaves sale', function (string $how): void {
    expect($this->ad->shouldBeSearchable())->toBeTrue();
    Sanctum::actingAs($this->seller, ['*']);

    leaveSale($how);

    $ad = Ad::withTrashed()->findOrFail($this->ad->id);

    expect($ad->trashed() || ! $ad->shouldBeSearchable())->toBeTrue();
})->with(['sold', 'expired', 'blocked', 'deleted']);

it('answers a public visitor with not found once the ad is suspended, expired or deleted', function (string $how): void {
    Sanctum::actingAs($this->seller, ['*']);
    leaveSale($how);
    $this->app['auth']->forgetGuards();

    getJson("/api/v1/ads/{$this->ad->id}")->assertNotFound();
})->with(['expired', 'blocked', 'deleted']);

it('keeps a sold ad readable by direct link so old chats still open', function (): void {
    Sanctum::actingAs($this->seller, ['*']);
    leaveSale('sold');
    $this->app['auth']->forgetGuards();

    getJson("/api/v1/ads/{$this->ad->id}")->assertOk()->assertJsonPath('data.status', 'sold');
});
