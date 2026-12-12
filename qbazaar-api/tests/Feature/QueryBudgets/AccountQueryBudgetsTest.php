<?php

declare(strict_types=1);

use App\Enums\AdStatus;
use App\Enums\MessageType;
use App\Models\Ad;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Offer;
use App\Models\SavedSearch;
use App\Models\User;
use App\Notifications\Ads\AdApprovedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;

use Tests\Concerns\AssertsQueryBudgets;
use Tests\Concerns\BuildsBusyMarketplace;

uses(RefreshDatabase::class, AssertsQueryBudgets::class, BuildsBusyMarketplace::class);

/*
 * Query budgets of the signed-in lists, the N+1 guard: chats, messages,
 * notifications, favourites, the seller's own ads and saved searches, each
 * with a full page of rows from several people, so one query per row would
 * overshoot a budget many times over. See CatalogQueryBudgetsTest for what to
 * do when a budget fails.
 */

beforeEach(function (): void {
    $this->seedReferenceData();
    $this->sellers = $this->busyBusinesses(8);
    $this->viewer = User::factory()->create();
    Sanctum::actingAs($this->viewer, ['*']);
});

/** A chat about the ad with messages from both sides, as the buyer's inbox lists it. */
function chatAbout(Ad $ad, User $buyer, int $sellerMessages, int $buyerMessages): Conversation
{
    $conversation = Conversation::factory()->create([
        'ad_id' => $ad->id,
        'buyer_id' => $buyer->id,
        'seller_id' => $ad->user_id,
        'last_message_at' => now(),
    ]);
    Message::factory()->count($sellerMessages)->create(['conversation_id' => $conversation->id, 'sender_id' => $ad->user_id]);
    Message::factory()->count($buyerMessages)->create(['conversation_id' => $conversation->id, 'sender_id' => $buyer->id]);

    return $conversation;
}

it('lists the inbox within budget', function (): void {
    foreach ($this->listBusyAds($this->sellers, 22) as $ad) {
        chatAbout($ad, $this->viewer, sellerMessages: 2, buyerMessages: 1);
    }

    $inbox = $this->assertQueryBudget(8, fn () => getJson('/api/v1/conversations')->assertOk()->assertJsonCount(20, 'data'));

    expect(collect($inbox->json('data'))->pluck('other_participant.avatar_thumb')->filter()->count())->toBe(20);
});

it('lists the messages of a chat within budget', function (): void {
    $ad = $this->listBusyAds($this->sellers, 1)->first();
    $conversation = chatAbout($ad, $this->viewer, sellerMessages: 20, buyerMessages: 20);

    // Only one offer per buyer and ad may stay open, so the earlier rounds were turned down.
    foreach (range(1, 3) as $round) {
        $message = Message::factory()->create([
            'conversation_id' => $conversation->id,
            'sender_id' => $this->viewer->id,
            'type' => MessageType::OFFER->value,
            'body' => "offer {$round}",
        ]);
        $offer = $round === 3 ? Offer::factory()->pending() : Offer::factory()->rejected();
        $offer->create([
            'conversation_id' => $conversation->id,
            'ad_id' => $ad->id,
            'buyer_id' => $this->viewer->id,
            'seller_id' => $ad->user_id,
            'message_id' => $message->id,
            'amount' => 100 * $round,
        ]);
    }

    // Both avatars come from one eager load, not one media query per sender.
    $messages = $this->assertQueryBudget(7, fn () => getJson("/api/v1/conversations/{$conversation->id}/messages")->assertOk()->assertJsonCount(43, 'data'));
    $sellerAvatars = collect($messages->json('data'))->where('sender_id', $ad->user_id)->pluck('sender.avatar_thumb_url');

    expect($sellerAvatars)->toHaveCount(20)
        ->and($sellerAvatars->filter()->count())->toBe(20);
});

it('lists notifications within budget', function (): void {
    $rows = [];
    foreach (range(1, 25) as $number) {
        $rows[] = [
            'id' => (string) Str::uuid(),
            'type' => AdApprovedNotification::class,
            'category' => 'ad.approved',
            'notifiable_type' => $this->viewer->getMorphClass(),
            'notifiable_id' => $this->viewer->getKey(),
            'data' => json_encode(['category' => 'ad.approved', 'title' => "Your ad {$number} is live", 'body' => 'Approved.']),
            'read_at' => $number % 2 === 0 ? now() : null,
            'created_at' => now()->subMinutes($number),
            'updated_at' => now()->subMinutes($number),
        ];
    }
    DB::table('notifications')->insert($rows);

    $this->assertQueryBudget(2, fn () => getJson('/api/v1/account/notifications')->assertOk()->assertJsonCount(20, 'data'));
});

it('lists favourites within budget, live and sold ads alike', function (): void {
    $live = $this->listBusyAds($this->sellers, 18);
    $sold = $this->listBusyAds($this->sellers, 2, ['status' => AdStatus::SOLD->value]);
    $this->favoriteEach($this->viewer, $live->concat($sold));

    // One more than before: the viewer's block pairs (cached afterwards).
    $this->assertQueryBudget(11, fn () => getJson('/api/v1/account/favorites')->assertOk()->assertJsonCount(20, 'data'));
});

it('lists the seller own ads within budget', function (): void {
    $mine = collect([$this->viewer]);
    $live = $this->listBusyAds($mine, 14);
    $this->listBusyAds($mine, 3, ['status' => AdStatus::DRAFT->value, 'published_at' => null]);
    $this->listBusyAds($mine, 3, ['status' => AdStatus::PENDING->value]);

    foreach ($live->take(6) as $ad) {
        chatAbout($ad, User::factory()->create(), sellerMessages: 1, buyerMessages: 1);
    }

    $this->assertQueryBudget(10, fn () => getJson('/api/v1/account/ads')->assertOk()->assertJsonCount(20, 'data'));
});

it('lists saved searches within budget', function (): void {
    foreach (range(1, 10) as $number) {
        SavedSearch::query()->create([
            'user_id' => $this->viewer->id,
            'name' => "Saved search {$number}",
            'query_params' => ['q' => "camera {$number}", 'sort' => 'price_asc'],
        ]);
    }

    $this->assertQueryBudget(1, fn () => getJson('/api/v1/account/saved-searches')->assertOk()->assertJsonCount(10, 'data'));
});
