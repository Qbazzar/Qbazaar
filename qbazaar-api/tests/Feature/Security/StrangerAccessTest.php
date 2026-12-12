<?php

declare(strict_types=1);

use App\Enums\AdStatus;
use App\Enums\OfferStatus;
use App\Enums\OrderStatus;
use App\Enums\PurchaseRequestStatus;
use App\Exceptions\ErrorCode;
use App\Models\Offer;
use App\Models\PurchaseRequest;
use App\Models\SavedSearch;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\Concerns\CreatesAds;
use Tests\Concerns\PlacesOrders;

/*
 * Client acceptance, axis 7: a signed-in user who is NOT part of a record
 * (a "stranger") can neither read it nor change it, and the record is left
 * exactly as it was. Every test signs in as the stranger on the real route.
 */

uses(RefreshDatabase::class, CreatesAds::class, PlacesOrders::class);

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    Bus::fake();
    config(['scout.driver' => null]);

    $this->seedReferenceData();
    $this->owner = User::factory()->phoneVerified()->create();
    $this->stranger = User::factory()->phoneVerified()->create();
    $this->ad = $this->makeAd($this->owner, ['status' => AdStatus::ACTIVE->value, 'price' => '250.00', 'quantity' => 3]);
});

function imageIdsOf(object $ad): array
{
    return Media::query()
        ->where('model_type', $ad::class)
        ->where('model_id', $ad->id)
        ->orderBy('order_column')
        ->pluck('id')
        ->map(fn ($id): int => (int) $id)
        ->all();
}

function strangerPendingRequest(object $test): PurchaseRequest
{
    $buyer = User::factory()->phoneVerified()->create();
    $test->actingAs($buyer, 'sanctum')
        ->postJson('/api/v1/ads/' . $test->ad->id . '/purchase-requests', ['quantity' => 1])
        ->assertCreated();

    return PurchaseRequest::query()->where('buyer_id', $buyer->id)->firstOrFail();
}

// --- Ad images ---------------------------------------------------------

it('stops a stranger from uploading photos to someone else\'s ad', function (): void {
    $this->actingAs($this->stranger, 'sanctum')
        ->post('/api/v1/ads/' . $this->ad->id . '/images', [
            'images' => [UploadedFile::fake()->image('intruder.jpg', 200, 200)],
        ], ['Accept' => 'application/json'])
        ->assertForbidden();

    expect(imageIdsOf($this->ad))->toBe([]);
});

it('stops a stranger from deleting a photo of someone else\'s ad', function (): void {
    $this->attachImageRows($this->ad, 1);
    $mediaId = imageIdsOf($this->ad)[0];

    $this->actingAs($this->stranger, 'sanctum')
        ->deleteJson('/api/v1/media/' . $mediaId)
        ->assertForbidden();

    expect(imageIdsOf($this->ad))->toBe([$mediaId]);
});

it('stops a stranger from re-ordering the photos of someone else\'s ad', function (): void {
    $this->attachImageRows($this->ad, 3);
    $before = imageIdsOf($this->ad);

    $this->actingAs($this->stranger, 'sanctum')
        ->postJson('/api/v1/ads/' . $this->ad->id . '/images/reorder', ['order' => array_reverse($before)])
        ->assertForbidden();

    expect(imageIdsOf($this->ad))->toBe($before);
});

it('lets the owner manage the same photos the stranger was refused', function (): void {
    $this->attachImageRows($this->ad, 2);
    $before = imageIdsOf($this->ad);

    $this->actingAs($this->owner, 'sanctum')
        ->postJson('/api/v1/ads/' . $this->ad->id . '/images/reorder', ['order' => array_reverse($before)])
        ->assertNoContent();

    $this->actingAs($this->owner, 'sanctum')
        ->deleteJson('/api/v1/media/' . $before[0])
        ->assertNoContent();
});

// --- Purchase requests -------------------------------------------------

it('stops a stranger from editing or rejecting someone else\'s purchase request', function (): void {
    $request = strangerPendingRequest($this);
    $stranger = $this->stranger;

    $this->actingAs($stranger, 'sanctum')
        ->putJson('/api/v1/purchase-requests/' . $request->id, ['quantity' => 3])
        ->assertNotFound()
        ->assertJsonPath('error.code', ErrorCode::PURCHASE_REQUEST_NOT_FOUND->value);
    $this->actingAs($stranger, 'sanctum')
        ->postJson('/api/v1/purchase-requests/' . $request->id . '/reject')
        ->assertNotFound()
        ->assertJsonPath('error.code', ErrorCode::PURCHASE_REQUEST_NOT_FOUND->value);

    $request->refresh();
    expect($request->status)->toBe(PurchaseRequestStatus::PENDING)
        ->and($request->quantity)->toBe(1);
});

it('lets any verified signed-in user ask to buy a live ad, but not the ad\'s own seller', function (): void {
    $this->actingAs($this->stranger, 'sanctum')
        ->postJson('/api/v1/ads/' . $this->ad->id . '/purchase-requests', ['quantity' => 1])
        ->assertCreated();

    $this->actingAs($this->owner, 'sanctum')
        ->postJson('/api/v1/ads/' . $this->ad->id . '/purchase-requests', ['quantity' => 1])
        ->assertStatus(422)
        ->assertJsonPath('error.code', ErrorCode::PURCHASE_REQUEST_OWN_AD->value);

    expect(PurchaseRequest::query()->count())->toBe(1);
});

it('hides an ad the buyer cannot see, answering as if it did not exist', function (string $case): void {
    $ad = match ($case) {
        'draft' => $this->makeAd($this->owner, ['status' => AdStatus::DRAFT->value, 'price' => '100.00']),
        'expired' => $this->makeAd($this->owner, ['status' => AdStatus::EXPIRED->value, 'price' => '100.00']),
        'pending review' => $this->makeAd($this->owner, ['status' => AdStatus::PENDING->value, 'price' => '100.00']),
        'suspended seller' => tap($this->makeAd($this->owner, ['status' => AdStatus::ACTIVE->value, 'price' => '100.00']), function ($ad): void {
            $ad->forceFill(['seller_active' => false])->save();
        }),
    };

    $this->actingAs($this->stranger, 'sanctum')
        ->postJson('/api/v1/ads/' . $ad->id . '/purchase-requests', ['quantity' => 1])
        ->assertNotFound()
        ->assertJsonPath('error.code', ErrorCode::AD_NOT_FOUND->value);

    expect(PurchaseRequest::query()->count())->toBe(0);
})->with(['draft', 'expired', 'pending review', 'suspended seller']);

it('tells the buyer a sold ad can no longer be bought', function (): void {
    $sold = $this->makeAd($this->owner, ['status' => AdStatus::SOLD->value, 'price' => '100.00']);

    $this->actingAs($this->stranger, 'sanctum')
        ->postJson('/api/v1/ads/' . $sold->id . '/purchase-requests', ['quantity' => 1])
        ->assertStatus(422)
        ->assertJsonPath('error.code', ErrorCode::PURCHASE_REQUEST_AD_NOT_AVAILABLE->value);

    expect(PurchaseRequest::query()->count())->toBe(0);
});

it('refuses a guest who tries to ask to buy', function (): void {
    $this->postJson('/api/v1/ads/' . $this->ad->id . '/purchase-requests', ['quantity' => 1])
        ->assertUnauthorized();

    expect(PurchaseRequest::query()->count())->toBe(0);
});

// --- Offers ------------------------------------------------------------

it('stops a stranger from rejecting or withdrawing someone else\'s offer', function (): void {
    $offer = $this->pendingOffer($this->owner, User::factory()->phoneVerified()->create(), $this->ad);

    $this->actingAs($this->stranger, 'sanctum')->postJson('/api/v1/offers/' . $offer->id . '/reject')
        ->assertNotFound()
        ->assertJsonPath('error.code', ErrorCode::OFFER_NOT_FOUND->value);
    $this->actingAs($this->stranger, 'sanctum')->postJson('/api/v1/offers/' . $offer->id . '/withdraw')
        ->assertNotFound()
        ->assertJsonPath('error.code', ErrorCode::OFFER_NOT_FOUND->value);

    expect($offer->fresh()->status)->toBe(OfferStatus::PENDING);
});

it('keeps each side of an offer to its own action', function (): void {
    $offer = $this->pendingOffer($this->owner, User::factory()->phoneVerified()->create(), $this->ad);
    $proposer = User::query()->findOrFail($offer->proposerId());
    $responder = User::query()->findOrFail($offer->responderId());

    $this->actingAs($proposer, 'sanctum')->postJson('/api/v1/offers/' . $offer->id . '/accept')->assertForbidden();
    $this->actingAs($proposer, 'sanctum')->postJson('/api/v1/offers/' . $offer->id . '/reject')->assertForbidden();
    $this->actingAs($responder, 'sanctum')->postJson('/api/v1/offers/' . $offer->id . '/withdraw')->assertForbidden();

    expect(Offer::query()->findOrFail($offer->id)->status)->toBe(OfferStatus::PENDING);
});

// --- Orders ------------------------------------------------------------

it('stops a stranger from reporting a problem with, or confirming receipt of, someone else\'s order', function (): void {
    $buyer = User::factory()->phoneVerified()->create();
    $order = $this->placeOrder($this->owner, $buyer);
    $status = $order->fresh()->status;

    $this->actingAs($this->stranger, 'sanctum')
        ->postJson('/api/v1/orders/' . $order->id . '/report-problem', ['reason' => 'The item was never handed over to me.'])
        ->assertNotFound()
        ->assertJsonPath('error.code', ErrorCode::ORDER_NOT_FOUND->value);
    $this->actingAs($this->stranger, 'sanctum')
        ->postJson('/api/v1/orders/' . $order->id . '/confirm-receipt')
        ->assertNotFound()
        ->assertJsonPath('error.code', ErrorCode::ORDER_NOT_FOUND->value);

    expect($order->fresh()->status)->toBe($status);
});

it('keeps each side of an order to its own action', function (): void {
    $buyer = User::factory()->phoneVerified()->create();
    $order = $this->placeOrder($this->owner, $buyer);

    $this->actingAs($buyer, 'sanctum')->postJson('/api/v1/orders/' . $order->id . '/confirm-handover')->assertForbidden();
    $this->actingAs($this->owner, 'sanctum')
        ->postJson('/api/v1/orders/' . $order->id . '/report-problem', ['reason' => 'Trying to dispute my own sale.'])
        ->assertForbidden();

    expect($order->fresh()->status)->toBe($status);
});

// --- Support tickets ---------------------------------------------------

it('stops a stranger from replying on someone else\'s support ticket', function (): void {
    $ticket = SupportTicket::query()->create([
        'user_id' => $this->owner->id,
        'subject' => 'Cannot publish my ad',
        'category' => 'technical',
        'body' => 'The publish button keeps spinning forever.',
    ]);

    $this->actingAs($this->stranger, 'sanctum')
        ->postJson('/api/v1/account/support/tickets/' . $ticket->id . '/reply', ['body' => 'I am reading your ticket.'])
        ->assertForbidden()
        ->assertJsonPath('error.code', ErrorCode::TICKET_FORBIDDEN->value);

    expect($ticket->replies()->count())->toBe(0);
});

// --- Saved searches ----------------------------------------------------

it('stops a stranger from renaming or switching alerts on someone else\'s saved search', function (): void {
    $saved = SavedSearch::query()->create([
        'user_id' => $this->owner->id,
        'name' => 'Beach apartments',
        'query_params' => ['category_slug' => 'real-estate'],
    ]);

    $this->actingAs($this->stranger, 'sanctum')
        ->patchJson('/api/v1/account/saved-searches/' . $saved->id, ['name' => 'Hijacked'])
        ->assertNotFound()
        ->assertJsonPath('error.code', ErrorCode::SEARCH_SAVED_NOT_FOUND->value);

    expect($saved->fresh()->name)->toBe('Beach apartments');
});
