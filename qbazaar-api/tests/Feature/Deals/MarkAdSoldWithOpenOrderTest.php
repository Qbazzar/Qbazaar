<?php

declare(strict_types=1);

use App\Enums\AdStatus;
use App\Enums\OrderStatus;
use App\Models\Ad;
use App\Models\DealStatusChange;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAds;
use Tests\Concerns\PlacesOrders;

uses(RefreshDatabase::class, CreatesAds::class, PlacesOrders::class);

beforeEach(function (): void {
    $this->seedReferenceData();
    $this->seller = User::factory()->create();
    $this->buyer = User::factory()->create();
});

function markSold(User $actor, string $adId)
{
    return test()->actingAs($actor, 'sanctum')->postJson('/api/v1/ads/' . $adId . '/mark-sold');
}

it('cancels the order waiting for the handover when the seller marks the ad sold, and tells the buyer', function (): void {
    $order = $this->orderAwaitingHandover($this->seller, $this->buyer);

    markSold($this->seller, $order->ad_id)->assertOk();

    $change = DealStatusChange::query()->where('subject_id', $order->id)->where('to_status', 'cancelled')->sole();

    expect($order->refresh()->status)->toBe(OrderStatus::CANCELLED)
        ->and($order->cancellation_reason)->toBe('ad_sold')
        ->and($order->cancelled_by)->toBe($this->seller->id)
        ->and($change->actor_id)->toBe($this->seller->id)
        ->and($change->reason)->toBe('ad_sold')
        ->and(Ad::query()->find($order->ad_id)->status)->toBe(AdStatus::SOLD)
        ->and($this->buyer->notifications()->where('data->category', 'order.cancelled_ad_sold')->count())->toBe(1)
        ->and($this->seller->notifications()->where('data->category', 'order.cancelled_ad_sold')->count())->toBe(0);
});

it('also cancels an order still waiting for checkout', function (): void {
    $order = $this->placeOrder($this->seller, $this->buyer);

    markSold($this->seller, $order->ad_id)->assertOk();

    expect($order->refresh()->status)->toBe(OrderStatus::CANCELLED);
});

it('marks an ad without any order as sold as before', function (): void {
    $ad = $this->makeAd($this->seller, ['status' => AdStatus::ACTIVE->value]);

    markSold($this->seller, $ad->id)->assertOk();

    expect($ad->refresh()->status)->toBe(AdStatus::SOLD);
});

it('does not let another user mark the ad sold or touch its order', function (): void {
    $order = $this->orderAwaitingHandover($this->seller, $this->buyer);

    markSold($this->buyer, $order->ad_id)->assertForbidden();

    expect($order->refresh()->status)->toBe(OrderStatus::AWAITING_HANDOVER);
});
