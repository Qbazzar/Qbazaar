<?php

declare(strict_types=1);

use App\Enums\OfferStatus;
use App\Jobs\Offers\ExpireOldOffersJob;
use App\Models\Conversation;
use App\Models\DealStatusChange;
use App\Models\Offer;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAds;
use Tests\Concerns\PlacesOrders;

uses(RefreshDatabase::class, CreatesAds::class, PlacesOrders::class);

beforeEach(function (): void {
    $this->seedReferenceData();
    $this->seller = User::factory()->phoneVerified()->create();
    $this->buyer = User::factory()->phoneVerified()->create();
});

function inboxCategories(User $user): array
{
    return $user->notifications()->get()->pluck('data.category')->all();
}

it('answers a second click on accept with the same success and one order', function (): void {
    $offer = $this->pendingOffer($this->seller, $this->buyer);
    $this->actingAs($this->seller, 'sanctum');

    $this->postJson('/api/v1/offers/' . $offer->id . '/accept')->assertOk()->assertJsonPath('data.status', 'accepted');
    $this->postJson('/api/v1/offers/' . $offer->id . '/accept')->assertOk()->assertJsonPath('data.status', 'accepted');

    expect(Order::query()->where('source_id', $offer->id)->count())->toBe(1);
});

it('does not repeat any side effect when the seller accepts the same offer again', function (): void {
    $offer = $this->pendingOffer($this->seller, $this->buyer);
    $this->actingAs($this->seller, 'sanctum');

    $first = $this->postJson('/api/v1/offers/' . $offer->id . '/accept')->assertOk();
    $second = $this->postJson('/api/v1/offers/' . $offer->id . '/accept')->assertOk();

    expect($second->json('data'))->toBe($first->json('data'))
        ->and(DealStatusChange::query()->where('subject_id', $offer->id)->where('to_status', 'accepted')->count())->toBe(1)
        ->and(inboxCategories($this->buyer))->toEqualCanonicalizing(['offer.accepted', 'order.created']);
});

it('replays the first answer when accept is retried with the same idempotency key', function (): void {
    $offer = $this->pendingOffer($this->seller, $this->buyer);
    $key = '01HZY7Q4C9V3N8B2K6M5T1R0WX';
    $this->actingAs($this->seller, 'sanctum');

    $this->postJson('/api/v1/offers/' . $offer->id . '/accept', [], ['X-Idempotency-Key' => $key])->assertOk();
    $this->postJson('/api/v1/offers/' . $offer->id . '/accept', [], ['X-Idempotency-Key' => $key])
        ->assertOk()->assertHeader('X-Idempotent-Replay', 'true');
});

it('does not let the buyer accept their own offer twice either', function (): void {
    $offer = $this->pendingOffer($this->seller, $this->buyer);

    $this->actingAs($this->buyer, 'sanctum')->postJson('/api/v1/offers/' . $offer->id . '/accept')->assertForbidden();
});

it('puts a new offer in the seller inbox and nothing in the buyer inbox', function (): void {
    $ad = $this->makeAd($this->seller, ['status' => 'active']);
    $conversation = Conversation::query()->create(['ad_id' => $ad->id, 'buyer_id' => $this->buyer->id, 'seller_id' => $this->seller->id]);

    $this->actingAs($this->buyer, 'sanctum')->postJson('/api/v1/conversations/' . $conversation->id . '/offers', ['amount' => 150])->assertCreated();

    expect(inboxCategories($this->seller))->toBe(['offer.created'])
        ->and(inboxCategories($this->buyer))->toBe([]);
});

it('tells the right account about a counter-offer, an acceptance and a rejection', function (): void {
    $offer = $this->pendingOffer($this->seller, $this->buyer);

    $this->actingAs($this->seller, 'sanctum')->postJson('/api/v1/offers/' . $offer->id . '/counter', ['amount' => 180])->assertCreated();
    expect(inboxCategories($this->buyer))->toBe(['offer.countered'])
        ->and(inboxCategories($this->seller))->toBe([]);

    $counter = Offer::query()->where('parent_offer_id', $offer->id)->sole();
    $this->actingAs($this->buyer, 'sanctum')->postJson('/api/v1/offers/' . $counter->id . '/accept')->assertOk();
    expect(inboxCategories($this->seller))->toContain('offer.accepted');

    $second = $this->pendingOffer(User::factory()->create(), User::factory()->create());
    $this->actingAs($second->seller, 'sanctum')->postJson('/api/v1/offers/' . $second->id . '/reject')->assertOk();
    expect(inboxCategories($second->buyer))->toBe(['offer.rejected']);
});

it('tells the buyer in the inbox when their offer expires', function (): void {
    $offer = $this->pendingOffer($this->seller, $this->buyer);
    $offer->forceFill(['expires_at' => now()->subHour()])->save();

    dispatch_sync(new ExpireOldOffersJob);

    expect($offer->refresh()->status)->toBe(OfferStatus::EXPIRED)
        ->and(inboxCategories($this->buyer))->toBe(['offer.expired'])
        ->and(inboxCategories($this->seller))->toBe([]);
});
