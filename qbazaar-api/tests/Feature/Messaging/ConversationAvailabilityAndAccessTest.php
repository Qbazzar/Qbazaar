<?php

declare(strict_types=1);

use App\Enums\AdStatus;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;

use Tests\Concerns\CreatesAds;

uses(RefreshDatabase::class, CreatesAds::class);

beforeEach(function (): void {
    $this->seedReferenceData();
    $this->seller = User::factory()->create();
    $this->buyer = User::factory()->create();
    $this->ad = $this->makeAd($this->seller, ['status' => AdStatus::ACTIVE->value, 'published_at' => now()]);
    $this->conversation = Conversation::query()->create([
        'ad_id' => $this->ad->id,
        'buyer_id' => $this->buyer->id,
        'seller_id' => $this->seller->id,
    ]);
});

it('answers not found, like the other conversation endpoints, when a stranger opens a conversation', function (): void {
    Sanctum::actingAs(User::factory()->create(), ['*']);

    getJson("/api/v1/conversations/{$this->conversation->id}")
        ->assertNotFound()
        ->assertJsonPath('error.code', 'MSG_004');
});

it('still lets both people in the conversation open it', function (User $who): void {
    Sanctum::actingAs($who, ['*']);

    getJson("/api/v1/conversations/{$this->conversation->id}")->assertOk()->assertJsonPath('data.id', $this->conversation->id);
})->with([
    'the buyer' => fn () => test()->buyer,
    'the seller' => fn () => test()->seller,
]);

it('marks the chat ad as available, sold or unavailable in the inbox and in the conversation', function (string $status, string $expected): void {
    $this->ad->forceFill(['status' => $status])->save();
    Sanctum::actingAs($this->buyer, ['*']);

    $row = collect(getJson('/api/v1/conversations')->assertOk()->json('data'))->firstWhere('id', $this->conversation->id);

    expect($row['ad']['availability'])->toBe($expected)
        ->and($row['ad']['status'])->toBe($status)
        ->and($row['ad']['available'])->toBe($expected === 'available');
    getJson("/api/v1/conversations/{$this->conversation->id}")->assertOk()
        ->assertJsonPath('data.ad.availability', $expected)
        ->assertJsonPath('data.ad.status', $status)
        ->assertJsonPath('data.ad.available', $expected === 'available');
})->with([
    'live' => ['active', 'available'],
    'sold' => ['sold', 'sold'],
    'expired' => ['expired', 'unavailable'],
    'suspended' => ['blocked', 'unavailable'],
]);

it('shows an empty ad for a deleted ad so clients can say it is no longer available', function (): void {
    $this->ad->delete();
    Sanctum::actingAs($this->buyer, ['*']);

    $row = collect(getJson('/api/v1/conversations')->assertOk()->json('data'))->firstWhere('id', $this->conversation->id);

    expect($row['ad'])->toBeNull();
});
