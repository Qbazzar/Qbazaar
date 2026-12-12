<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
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
    $this->order = $this->orderAwaitingHandover($this->seller, $this->buyer);
});

function receipt(User $actor, string $orderId)
{
    return test()->actingAs($actor, 'sanctum')->postJson('/api/v1/orders/' . $orderId . '/confirm-receipt');
}

it('lets the buyer confirm they received a handed-over cash order and records who and when', function (): void {
    $this->actingAs($this->seller, 'sanctum')->postJson('/api/v1/orders/' . $this->order->id . '/confirm-handover')->assertOk();

    receipt($this->buyer, $this->order->id)->assertOk()->assertJsonPath('data.status', 'completed');

    $change = DealStatusChange::query()->where('subject_id', $this->order->id)->where('to_status', 'buyer_received')->sole();

    expect($this->order->refresh()->buyer_received_at)->not->toBeNull()
        ->and($change->actor_id)->toBe($this->buyer->id)
        ->and($this->seller->notifications()->where('data->category', 'order.receipt_confirmed')->count())->toBe(1);
});

it('shows the receipt confirmation on both sides of the order', function (): void {
    $this->actingAs($this->seller, 'sanctum')->postJson('/api/v1/orders/' . $this->order->id . '/confirm-handover')->assertOk();
    receipt($this->buyer, $this->order->id)->assertOk();

    foreach ([$this->buyer, $this->seller] as $viewer) {
        $this->actingAs($viewer, 'sanctum')->getJson('/api/v1/orders/' . $this->order->id)
            ->assertOk()
            ->assertJsonPath('data.completed_by', 'seller')
            ->assertJsonPath('data.buyer_received_at', $this->order->refresh()->buyer_received_at->toIso8601String());
    }
});

it('keeps the first receipt time when the buyer confirms twice', function (): void {
    $this->actingAs($this->seller, 'sanctum')->postJson('/api/v1/orders/' . $this->order->id . '/confirm-handover')->assertOk();
    receipt($this->buyer, $this->order->id)->assertOk();
    $first = $this->order->refresh()->buyer_received_at;

    $this->travel(2)->hours();
    receipt($this->buyer, $this->order->id)->assertOk();

    expect($this->order->refresh()->buyer_received_at->equalTo($first))->toBeTrue()
        ->and(DealStatusChange::query()->where('to_status', 'buyer_received')->count())->toBe(1);
});

it('refuses the receipt before the seller handed the order over', function (): void {
    receipt($this->buyer, $this->order->id)->assertUnprocessable();

    expect($this->order->refresh()->buyer_received_at)->toBeNull();
});

it('does not let the seller or a stranger confirm receipt for the buyer', function (): void {
    $this->actingAs($this->seller, 'sanctum')->postJson('/api/v1/orders/' . $this->order->id . '/confirm-handover')->assertOk();

    receipt($this->seller, $this->order->id)->assertForbidden();
    receipt(User::factory()->create(), $this->order->id)->assertNotFound();
    expect($this->order->refresh()->buyer_received_at)->toBeNull();
});

it('still lets the buyer report a problem after confirming receipt', function (): void {
    $this->actingAs($this->seller, 'sanctum')->postJson('/api/v1/orders/' . $this->order->id . '/confirm-handover')->assertOk();
    receipt($this->buyer, $this->order->id)->assertOk();

    $this->actingAs($this->buyer, 'sanctum')->postJson('/api/v1/orders/' . $this->order->id . '/report-problem', ['reason' => 'The screen is cracked'])->assertOk();

    expect($this->order->refresh()->status)->toBe(OrderStatus::DISPUTED);
});

it('refuses the acknowledgement on an order a dispute ruling or an admin settled', function (): void {
    $this->actingAs($this->seller, 'sanctum')->postJson('/api/v1/orders/' . $this->order->id . '/confirm-handover')->assertOk();
    $this->order->forceFill(['disputed_at' => now()])->save();

    receipt($this->buyer, $this->order->id)->assertUnprocessable();

    $this->order->forceFill(['disputed_at' => null, 'completed_by' => User::factory()->create()->id])->save();

    receipt($this->buyer, $this->order->id)->assertUnprocessable();
    expect($this->order->refresh()->buyer_received_at)->toBeNull();
});
