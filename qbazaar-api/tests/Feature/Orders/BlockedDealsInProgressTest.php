<?php

declare(strict_types=1);

use App\Data\Ledger\LedgerActor;
use App\Enums\LedgerAccountType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\Ad;
use App\Models\LedgerTransaction;
use App\Models\Order;
use App\Models\User;
use App\Services\Ledger\LedgerRecipes;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\PaymentGateways;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\CreatesAds;
use Tests\Concerns\PlacesOrders;

uses(RefreshDatabase::class, CreatesAds::class, PlacesOrders::class);

/*
 * A block must never trap a deal: money and goods that are already in motion
 * can still be finished or undone by both people, whoever blocked whom.
 */
beforeEach(function (): void {
    $this->seedReferenceData();
    Notification::fake();
    config(['qbazaar.commission.rate' => '5.00']);

    $this->seller = User::factory()->phoneVerified()->create();
    $this->buyer = User::factory()->phoneVerified()->create();
});

function blockBetween(User $blocker, User $blocked): void
{
    test()->actingAs($blocker, 'sanctum')->postJson("/api/v1/users/{$blocked->id}/block")->assertOk();
}

function orderCall(User $actor, Order $order, string $path, array $body = [])
{
    return test()->actingAs($actor, 'sanctum')->postJson("/api/v1/orders/{$order->id}/{$path}", $body);
}

function holdingGateway(): PaymentGateway
{
    return new class(app(LedgerRecipes::class)) implements PaymentGateway
    {
        public function __construct(private readonly LedgerRecipes $recipes) {}

        public function method(): PaymentMethod
        {
            return PaymentMethod::CASH;
        }

        public function holdsFundsInEscrow(): bool
        {
            return true;
        }

        public function settleHandover(Order $order, LedgerActor $actor): ?LedgerTransaction
        {
            return $this->recipes->releaseEscrow($order, $actor);
        }

        public function settleCancellation(Order $order, LedgerActor $actor): ?LedgerTransaction
        {
            return $this->recipes->refundOrderPayment($order, $actor);
        }
    };
}

it('lets either side cancel an accepted order that was not checked out yet, after a block, and frees the ad', function (string $canceller, string $blocker): void {
    $order = $this->placeOrder($this->seller, $this->buyer);
    expect($order->status)->toBe(OrderStatus::CREATED);
    blockBetween($this->{$blocker}, $this->{$blocker === 'seller' ? 'buyer' : 'seller'});

    orderCall($this->{$canceller}, $order, 'cancel', ['reason' => 'Changed my mind'])
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');

    expect(Ad::query()->findOrFail($order->ad_id)->isReserved())->toBeFalse();
})->with([
    'the buyer cancels after the seller blocked them' => ['buyer', 'seller'],
    'the seller cancels after the buyer blocked them' => ['seller', 'buyer'],
    'the buyer cancels after they blocked the seller' => ['buyer', 'buyer'],
    'the seller cancels after they blocked the buyer' => ['seller', 'seller'],
]);

it('lets either side cancel an order awaiting the handover after a block', function (string $canceller): void {
    $order = $this->orderAwaitingHandover($this->seller, $this->buyer);
    blockBetween($this->seller, $this->buyer);

    orderCall($this->{$canceller}, $order, 'cancel')->assertOk()->assertJsonPath('data.status', 'cancelled');
})->with(['buyer' => ['buyer'], 'seller' => ['seller']]);

it('lets the seller hand over, and the buyer see the order completed, after a block', function (): void {
    $order = $this->orderAwaitingHandover($this->seller, $this->buyer);
    blockBetween($this->buyer, $this->seller);

    orderCall($this->seller, $order, 'confirm-handover')->assertOk()->assertJsonPath('data.status', 'completed');

    $this->actingAs($this->buyer, 'sanctum')->getJson("/api/v1/orders/{$order->id}")->assertOk()->assertJsonPath('data.status', 'completed');
});

it('lets the buyer confirm receipt of an escrow order after a block', function (): void {
    app()->instance(PaymentGateways::class, new PaymentGateways(holdingGateway()));
    $order = $this->orderAwaitingHandover($this->seller, $this->buyer);
    app(LedgerRecipes::class)->receiveOrderPayment($order, LedgerAccountType::PLATFORM_BANK, LedgerActor::system());
    orderCall($this->seller, $order, 'confirm-handover')->assertOk();
    blockBetween($this->seller, $this->buyer);

    orderCall($this->buyer, $order, 'confirm-receipt')->assertOk()->assertJsonPath('data.status', 'completed');
});

it('lets the buyer report a problem and open a dispute after a block', function (): void {
    $order = $this->orderAwaitingHandover($this->seller, $this->buyer);
    orderCall($this->seller, $order, 'confirm-handover')->assertOk();
    blockBetween($this->seller, $this->buyer);

    orderCall($this->buyer, $order, 'report-problem', ['reason' => 'The phone does not turn on at all.'])
        ->assertOk()
        ->assertJsonPath('data.status', 'disputed');
});

it('lets the buyer review the seller after a block, and the seller still sees the review on the order', function (): void {
    $order = $this->orderAwaitingHandover($this->seller, $this->buyer);
    orderCall($this->seller, $order, 'confirm-handover')->assertOk();
    blockBetween($this->seller, $this->buyer);

    orderCall($this->buyer, $order, 'reviews', ['rating' => 4, 'comment' => 'Smooth handover'])
        ->assertCreated()
        ->assertJsonPath('data.review.rating', 4);

    $this->actingAs($this->seller, 'sanctum')->getJson("/api/v1/orders/{$order->id}")
        ->assertOk()
        ->assertJsonPath('data.review.rating', 4);
});
