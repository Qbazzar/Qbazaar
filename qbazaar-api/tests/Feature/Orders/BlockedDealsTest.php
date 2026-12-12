<?php

declare(strict_types=1);

use App\Enums\AdStatus;
use App\Models\Ad;
use App\Models\Order;
use App\Models\PurchaseRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesAds;
use Tests\Concerns\PlacesOrders;

uses(RefreshDatabase::class, CreatesAds::class, PlacesOrders::class);

beforeEach(function (): void {
    $this->seedReferenceData();
    config(['qbazaar.commission.rate' => '5.00']);
    $this->seller = User::factory()->phoneVerified()->create();
    $this->buyer = User::factory()->phoneVerified()->create();
    $this->ad = $this->makeAd($this->seller, ['status' => AdStatus::ACTIVE->value, 'price' => '250.00', 'quantity' => 3]);
});

function blockUser(User $blocker, User $blocked): void
{
    test()->actingAs($blocker, 'sanctum')->postJson("/api/v1/users/{$blocked->id}/block")->assertOk();
}

function sendPurchaseRequest(User $buyer, Ad $ad): TestResponse
{
    return test()->actingAs($buyer, 'sanctum')->postJson("/api/v1/ads/{$ad->id}/purchase-requests", ['quantity' => 1]);
}

it('refuses a purchase request from a buyer the seller has blocked', function (): void {
    blockUser($this->seller, $this->buyer);

    sendPurchaseRequest($this->buyer, $this->ad)->assertForbidden()->assertJsonPath('error.code', 'USER_006');

    expect(PurchaseRequest::query()->count())->toBe(0);
});

it('refuses a purchase request to a seller the buyer has blocked', function (): void {
    blockUser($this->buyer, $this->seller);

    sendPurchaseRequest($this->buyer, $this->ad)->assertForbidden()->assertJsonPath('error.code', 'USER_006');
});

it('accepts a purchase request again once the block is lifted', function (): void {
    blockUser($this->seller, $this->buyer);
    $this->actingAs($this->seller, 'sanctum')->deleteJson("/api/v1/users/{$this->buyer->id}/block")->assertNoContent();

    sendPurchaseRequest($this->buyer, $this->ad)->assertCreated();
});

it('stops the seller from accepting a pending request after blocking the buyer', function (): void {
    sendPurchaseRequest($this->buyer, $this->ad)->assertCreated();
    $request = PurchaseRequest::query()->sole();
    blockUser($this->seller, $this->buyer);

    $this->actingAs($this->seller, 'sanctum')->postJson("/api/v1/purchase-requests/{$request->id}/accept")
        ->assertForbidden()->assertJsonPath('error.code', 'USER_006');

    expect(Order::query()->count())->toBe(0);
});

it('stops a buyer from checking out an order of a seller who blocked them', function (): void {
    $order = $this->placeOrder($this->seller, $this->buyer);
    blockUser($this->seller, $this->buyer);

    $this->actingAs($this->buyer, 'sanctum')
        ->postJson("/api/v1/orders/{$order->id}/checkout", ['fulfillment' => 'pickup', 'payment_method' => 'cash'])
        ->assertForbidden()->assertJsonPath('error.code', 'USER_006');
});

it('stops the seller from accepting an offer from a buyer they blocked', function (): void {
    $offer = $this->pendingOffer($this->seller, $this->buyer);
    blockUser($this->seller, $this->buyer);

    $this->actingAs($this->seller, 'sanctum')->postJson("/api/v1/offers/{$offer->id}/accept")
        ->assertForbidden()->assertJsonPath('error.code', 'USER_006');

    expect(Order::query()->count())->toBe(0);
});
