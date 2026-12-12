<?php

declare(strict_types=1);

use App\Enums\AdStatus;
use App\Enums\OrderStatus;
use App\Enums\PlatformSetting;
use App\Enums\PurchaseRequestStatus;
use App\Jobs\Orders\CancelStaleOrdersJob;
use App\Jobs\PurchaseRequests\ExpireStalePurchaseRequestsJob;
use App\Models\Ad;
use App\Models\Conversation;
use App\Models\DealStatusChange;
use App\Models\PurchaseRequest;
use App\Models\User;
use App\Services\Settings\SettingsService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAds;
use Tests\Concerns\PlacesOrders;

uses(RefreshDatabase::class, CreatesAds::class, PlacesOrders::class);

beforeEach(function (): void {
    $this->seedReferenceData();
    $this->seller = User::factory()->create();
    $this->buyer = User::factory()->create();
});

function requestSentDaysAgo($test, int $days, PurchaseRequestStatus $status = PurchaseRequestStatus::PENDING): PurchaseRequest
{
    $ad = (fn () => $this->makeAd($this->seller, ['status' => AdStatus::ACTIVE->value]))->call($test);
    $conversation = Conversation::query()->create(['ad_id' => $ad->id, 'buyer_id' => $test->buyer->id, 'seller_id' => $test->seller->id]);

    return PurchaseRequest::factory()->create([
        'conversation_id' => $conversation->id,
        'ad_id' => $ad->id,
        'buyer_id' => $test->buyer->id,
        'seller_id' => $test->seller->id,
        'status' => $status,
        'created_at' => now()->subDays($days),
    ]);
}

it('expires a buy request the seller did not answer within the default 7 days and tells the buyer', function (): void {
    $stale = requestSentDaysAgo($this, 8);

    dispatch_sync(new ExpireStalePurchaseRequestsJob);

    $change = DealStatusChange::query()->where('subject_id', $stale->id)->where('to_status', 'expired')->sole();

    expect($stale->refresh()->status)->toBe(PurchaseRequestStatus::EXPIRED)
        ->and($stale->expired_at)->not->toBeNull()
        ->and($change->actor_id)->toBeNull()
        ->and($change->reason)->toBe('expired')
        ->and($this->buyer->notifications()->where('data->category', 'purchase_request.expired')->count())->toBe(1)
        ->and($this->seller->notifications()->count())->toBe(0);
});

it('leaves a recent buy request and an already answered one alone', function (): void {
    $recent = requestSentDaysAgo($this, 2);
    $answered = requestSentDaysAgo($this, 30, PurchaseRequestStatus::REJECTED);

    dispatch_sync(new ExpireStalePurchaseRequestsJob);

    expect($recent->refresh()->status)->toBe(PurchaseRequestStatus::PENDING)
        ->and($answered->refresh()->status)->toBe(PurchaseRequestStatus::REJECTED);
});

it('uses the number of days the admin set for buy request expiry', function (): void {
    $request = requestSentDaysAgo($this, 4);
    app(SettingsService::class)->put(PlatformSetting::PURCHASE_REQUEST_EXPIRY_DAYS, 3, User::factory()->create());

    dispatch_sync(new ExpireStalePurchaseRequestsJob);

    expect($request->refresh()->status)->toBe(PurchaseRequestStatus::EXPIRED);
});

it('expires a buy request only once when the sweep runs twice', function (): void {
    $request = requestSentDaysAgo($this, 9);

    dispatch_sync(new ExpireStalePurchaseRequestsJob);
    dispatch_sync(new ExpireStalePurchaseRequestsJob);

    expect(DealStatusChange::query()->where('subject_id', $request->id)->where('to_status', 'expired')->count())->toBe(1)
        ->and($this->buyer->notifications()->count())->toBe(1);
});

it('cancels an order nobody completed for 14 days, frees the ad and tells both sides', function (): void {
    $order = $this->orderAwaitingHandover($this->seller, $this->buyer);
    $order->forceFill(['created_at' => now()->subDays(15)])->save();

    dispatch_sync(new CancelStaleOrdersJob);

    $change = DealStatusChange::query()->where('subject_id', $order->id)->where('to_status', 'cancelled')->sole();

    expect($order->refresh()->status)->toBe(OrderStatus::CANCELLED)
        ->and($order->cancellation_reason)->toBe('expired')
        ->and($order->active_ad_id)->toBeNull()
        ->and($change->actor_id)->toBeNull()
        ->and($change->reason)->toBe('expired')
        ->and(Ad::query()->find($order->ad_id)->isReserved())->toBeFalse()
        ->and($this->buyer->notifications()->where('data->category', 'order.cancelled_expired')->count())->toBe(1)
        ->and($this->seller->notifications()->where('data->category', 'order.cancelled_expired')->count())->toBe(1);
});

it('also cancels an order that never got past checkout', function (): void {
    $order = $this->placeOrder($this->seller, $this->buyer);
    $order->forceFill(['created_at' => now()->subDays(20)])->save();

    dispatch_sync(new CancelStaleOrdersJob);

    expect($order->refresh()->status)->toBe(OrderStatus::CANCELLED);
});

it('leaves a recent order and a completed order alone', function (): void {
    $fresh = $this->orderAwaitingHandover($this->seller, $this->buyer);
    $this->actingAs($this->seller, 'sanctum')->postJson('/api/v1/orders/' . $fresh->id . '/confirm-handover')->assertOk();
    $fresh->forceFill(['created_at' => now()->subDays(40)])->save();

    $young = $this->orderAwaitingHandover(User::factory()->create(), User::factory()->create());

    dispatch_sync(new CancelStaleOrdersJob);

    expect($fresh->refresh()->status)->toBe(OrderStatus::COMPLETED)
        ->and($young->refresh()->status)->toBe(OrderStatus::AWAITING_HANDOVER);
});

it('uses the number of days the admin set for stale orders and cancels once', function (): void {
    $order = $this->placeOrder($this->seller, $this->buyer);
    $order->forceFill(['created_at' => now()->subDays(5)])->save();
    app(SettingsService::class)->put(PlatformSetting::ORDER_STALE_EXPIRY_DAYS, 3, User::factory()->create());

    dispatch_sync(new CancelStaleOrdersJob);
    dispatch_sync(new CancelStaleOrdersJob);

    expect($order->refresh()->status)->toBe(OrderStatus::CANCELLED)
        ->and(DealStatusChange::query()->where('subject_id', $order->id)->where('to_status', 'cancelled')->count())->toBe(1)
        ->and($this->buyer->notifications()->count())->toBeGreaterThanOrEqual(1);
});

it('runs both sweeps every hour', function (): void {
    $names = collect(app(Schedule::class)->events())->map(fn ($event) => $event->description);

    expect($names)->toContain('purchase-requests.expire-stale')->toContain('orders.cancel-stale');
});
