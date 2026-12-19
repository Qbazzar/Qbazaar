<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Enums\SettlementStatus;
use App\Enums\WithdrawalStatus;
use App\Models\Ad;
use App\Models\Conversation;
use App\Models\Favorite;
use App\Models\Message;
use App\Models\Offer;
use App\Models\Order;
use App\Models\PurchaseRequest;
use App\Models\Report;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A small marketplace of fake sellers around one real member, for tests of
 * the demo purge. Needs CreatesAds and ManagesMoney next to it.
 */
trait BuildsDemoWorld
{
    /** @return array{0: User, 1: Ad} a seller with an ad, a photo, a deal, money and complaints around it */
    protected function buildSeller(string $email, User $buyer): array
    {
        $seller = User::factory()->create(['email' => $email]);
        $ad = $this->makeAd($seller, ['status' => 'active']);
        $ad->addMedia(UploadedFile::fake()->image('photo.jpg', 40, 40))->toMediaCollection('images');
        $chat = Conversation::factory()->create(['ad_id' => $ad->id, 'buyer_id' => $buyer->id, 'seller_id' => $seller->id]);
        $deal = ['conversation_id' => $chat->id, 'ad_id' => $ad->id, 'buyer_id' => $buyer->id, 'seller_id' => $seller->id];
        Message::factory()->create(['conversation_id' => $chat->id, 'sender_id' => $seller->id]);
        Offer::factory()->create($deal);
        PurchaseRequest::factory()->create($deal);
        Order::factory()->create(['ad_id' => $ad->id, 'buyer_id' => $buyer->id, 'seller_id' => $seller->id]);
        $this->owesCommission($seller, '5.00');
        $this->withdrawalOf($seller, WithdrawalStatus::PENDING);
        $this->settlementOf($seller, SettlementStatus::PENDING);
        Report::factory()->create(['reporter_id' => $buyer->id, 'target_id' => $ad->id]);
        Favorite::query()->create(['user_id' => $buyer->id, 'ad_id' => $ad->id]);
        DB::table('support_tickets')->insert([
            'id' => (string) Str::ulid(), 'user_id' => $seller->id, 'subject' => 'Help', 'category' => 'general',
            'body' => 'x', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$seller, $ad];
    }

    /** @return array<string, User|Ad> */
    protected function seedDemoWorld(): array
    {
        $member = User::factory()->create(['email' => 'someone@example.com']);
        $memberAd = $this->makeAd($member, ['status' => 'active']);
        $memberAd->addMedia(UploadedFile::fake()->image('mine.jpg', 40, 40))->toMediaCollection('images');
        $this->fundWallet($member, '20.00');

        $persona = User::factory()->create(['email' => 'seller01@demo.qbazaar.qa']);
        $this->makeAd($persona, ['status' => 'active']);
        [$demoSeller, $demoAd] = $this->buildSeller('seller02@demo.qbazaar.qa', $member);
        [$loadSeller] = $this->buildSeller('load1.u000001@load-test.invalid', $member);
        $staff = User::factory()->create(['email' => 'mod@demo.qbazaar.qa']);
        $staff->assignRole('moderator');
        Favorite::query()->create(['user_id' => $member->id, 'ad_id' => $memberAd->id]);

        return compact('member', 'memberAd', 'demoSeller', 'demoAd', 'loadSeller', 'persona', 'staff');
    }
}
