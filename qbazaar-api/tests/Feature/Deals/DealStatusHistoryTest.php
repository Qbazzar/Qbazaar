<?php

declare(strict_types=1);

use App\Enums\PaymentMethod;
use App\Models\DealStatusChange;
use App\Models\Offer;
use App\Models\User;
use App\Services\Orders\OrderTransitionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAds;
use Tests\Concerns\PlacesOrders;

uses(RefreshDatabase::class, CreatesAds::class, PlacesOrders::class);

beforeEach(function (): void {
    $this->seedReferenceData();
    $this->seller = User::factory()->create();
    $this->buyer = User::factory()->create();
});

function historyOf($test, User $viewer, string $orderId)
{
    return $test->actingAs($viewer, 'sanctum')->getJson('/api/v1/orders/' . $orderId . '/history');
}

it('records who accepted an offer and who completed the order', function (): void {
    $offer = $this->pendingOffer($this->seller, $this->buyer);
    $order = $this->acceptOffer($offer);
    app(OrderTransitionService::class)->awaitHandover($order, PaymentMethod::CASH);
    $this->actingAs($this->seller, 'sanctum')->postJson('/api/v1/orders/' . $order->id . '/confirm-handover')->assertOk();

    expect($offer->refresh()->accepted_by)->toBe($this->seller->id)
        ->and($order->refresh()->completed_by)->toBe($this->seller->id);
});

it('shows both the buyer and the seller the order timeline with who did each step', function (): void {
    $order = $this->placeOrder($this->seller, $this->buyer);
    $this->actingAs($this->seller, 'sanctum')->postJson('/api/v1/orders/' . $order->id . '/cancel', ['reason' => 'Changed my mind'])->assertOk();

    foreach ([$this->buyer, $this->seller] as $viewer) {
        $steps = historyOf($this, $viewer, $order->id)->assertOk()->json('data');
        $summary = collect($steps)->map(fn (array $step): string => $step['subject'] . ':' . $step['to_status'] . ':' . $step['actor_role'])->all();

        expect($summary)->toContain('offer:accepted:seller')
            ->toContain('order:created:seller')
            ->toContain('order:cancelled:seller')
            ->and(collect($steps)->firstWhere('to_status', 'cancelled')['reason'])->toBe('Changed my mind');
    }
});

it('keeps the order timeline from strangers', function (): void {
    $order = $this->placeOrder($this->seller, $this->buyer);

    historyOf($this, User::factory()->create(), $order->id)->assertNotFound();
});

it('writes one history row per status move, never two for the same move', function (): void {
    $order = $this->placeOrder($this->seller, $this->buyer);
    $this->actingAs($this->seller, 'sanctum')->postJson('/api/v1/orders/' . $order->id . '/cancel')->assertOk();
    $this->actingAs($this->seller, 'sanctum')->postJson('/api/v1/orders/' . $order->id . '/cancel')->assertOk();

    expect(DealStatusChange::query()->where('subject_id', $order->id)->where('to_status', 'cancelled')->count())->toBe(1);
});

it('blames the platform, not the signed-in seller, when accepting one offer closes the others', function (): void {
    $ad = $this->makeAd($this->seller, ['status' => 'active']);
    $other = $this->pendingOffer($this->seller, User::factory()->create(), $ad, '150.00');
    $accepted = $this->pendingOffer($this->seller, $this->buyer, $ad, '200.00');
    $this->acceptOffer($accepted);

    $closing = DealStatusChange::query()->where('subject_id', $other->id)->where('to_status', 'expired')->sole();

    expect($closing->actor_id)->toBeNull()
        ->and($closing->reason)->toBe('another_deal_accepted')
        ->and(Offer::query()->find($other->id)->status->value)->toBe('expired');
});
