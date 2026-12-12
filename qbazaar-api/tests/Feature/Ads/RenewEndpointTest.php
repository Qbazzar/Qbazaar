<?php

declare(strict_types=1);

use App\Enums\AdStatus;
use App\Models\User;
use App\Notifications\Ads\AdRenewedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\postJson;

use Tests\Concerns\CreatesAds;

uses(RefreshDatabase::class, CreatesAds::class);

beforeEach(function (): void {
    $this->seedReferenceData();
    $this->seller = User::factory()->create();
});

it('renews an expired ad back to active and extends expiry', function (): void {
    Sanctum::actingAs($this->seller, ['*']);

    $ad = $this->makeAd($this->seller, [
        'status' => AdStatus::EXPIRED->value,
        'published_at' => now()->subDays(60),
        'expires_at' => now()->subDay(),
    ]);

    $response = postJson("/api/v1/ads/{$ad->id}/renew", [], [
        'Accept' => 'application/json',
    ])->assertOk();

    expect($response->json('data.status'))->toBe(AdStatus::ACTIVE->value);

    $fresh = $ad->fresh();
    expect($fresh)->not->toBeNull();
    /** @phpstan-ignore-next-line */
    expect($fresh->expires_at->isFuture())->toBeTrue();
});

it('tells the owner in the app when the ad is renewed, with the new expiry date', function (): void {
    Notification::fake();
    Sanctum::actingAs($this->seller, ['*']);
    $ad = $this->makeAd($this->seller, ['status' => AdStatus::EXPIRED->value, 'expires_at' => now()->subDay()]);

    postJson("/api/v1/ads/{$ad->id}/renew")->assertOk();

    Notification::assertSentTo(
        $this->seller,
        AdRenewedNotification::class,
        fn (AdRenewedNotification $n): bool => $n->toArray($this->seller)['category'] === 'ad.renewed'
            && $n->toArray($this->seller)['ad_id'] === $ad->id
            && in_array('database', $n->via($this->seller), true)
            && ! in_array('mail', $n->via($this->seller), true),
    );
});

it('extends a live ad from its current expiry instead of from today', function (): void {
    Sanctum::actingAs($this->seller, ['*']);
    $current = now()->addDays(5)->startOfSecond();
    $ad = $this->makeAd($this->seller, ['status' => AdStatus::ACTIVE->value, 'published_at' => now(), 'expires_at' => $current]);

    postJson("/api/v1/ads/{$ad->id}/renew")->assertOk()->assertJsonPath('data.status', 'active');

    $lifetime = (int) config('qbazaar.ads.lifetime_days');
    expect($ad->fresh()->expires_at->equalTo($current->copy()->addDays($lifetime)))->toBeTrue();
});

it('lets the seller be warned again after a renewal', function (): void {
    Sanctum::actingAs($this->seller, ['*']);
    $ad = $this->makeAd($this->seller, [
        'status' => AdStatus::ACTIVE->value,
        'published_at' => now(),
        'expires_at' => now()->addDay(),
        'expiring_notified_at' => now(),
    ]);

    postJson("/api/v1/ads/{$ad->id}/renew")->assertOk();

    expect($ad->fresh()->expiring_notified_at)->toBeNull();
});

it('refuses to renew an ad that is sold, suspended, rejected or still a draft', function (AdStatus $status): void {
    Notification::fake();
    Sanctum::actingAs($this->seller, ['*']);
    $ad = $this->makeAd($this->seller, ['status' => $status->value]);

    postJson("/api/v1/ads/{$ad->id}/renew")->assertForbidden();

    expect($ad->fresh()->status)->toBe($status);
    Notification::assertNothingSent();
})->with([AdStatus::SOLD, AdStatus::BLOCKED, AdStatus::REJECTED, AdStatus::DRAFT]);

it('refuses to let someone else renew the ad', function (): void {
    Notification::fake();
    $ad = $this->makeAd($this->seller, ['status' => AdStatus::EXPIRED->value, 'expires_at' => now()->subDay()]);
    Sanctum::actingAs(User::factory()->create(), ['*']);

    postJson("/api/v1/ads/{$ad->id}/renew")->assertForbidden();

    expect($ad->fresh()->status)->toBe(AdStatus::EXPIRED);
    Notification::assertNothingSent();
});
