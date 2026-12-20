<?php

declare(strict_types=1);

namespace Database\Seeders\LoadTest;

use App\Enums\AdStatus;
use App\Models\Ad;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Test users for the chat and upload scenarios of the capacity run
 * (DOCS/LOAD-TEST.md): fixture members with a Sanctum token, a conversation
 * to write in and a draft listing of their own to upload photos to.
 *
 * Everything is written in a few bulk statements. The draft listing is one of
 * the member's fixture listings, turned into a draft and stripped of its
 * photo rows so the upload scenario starts with an empty ad. Run it before
 * the Meilisearch import, so the index never sees these listings as active.
 */
final class LoadUserTokens
{
    public const string TOKEN_NAME = 'k6';

    /**
     * @return list<array{token: string, user_id: string, conversation_id: string, ad_id: string}>
     *
     * @throws LoadFixtureException in production or when too few fixture members have two active listings
     */
    public function run(int $count): array
    {
        if (app()->isProduction()) {
            throw new LoadFixtureException('Load-test tokens are never issued in production.');
        }

        $members = $this->members($count);

        if ($members->count() < 2) {
            throw new LoadFixtureException('Too few fixture members own two active listings; run qbazaar:load-fixtures first.');
        }

        return DB::transaction(function () use ($members): array {
            $this->clearPreviousRun();
            $conversations = $this->writeConversations($members);
            $this->makeDrafts($members);

            return $this->rows($members, $conversations);
        });
    }

    /**
     * @return Collection<int, object{user_id: string, draft_ad: string, thread_ad: string}>
     */
    private function members(int $count): Collection
    {
        return DB::table('ads')
            ->join('users', 'users.id', '=', 'ads.user_id')
            ->where('users.email', 'like', '%@' . LoadFixtureIds::EMAIL_DOMAIN)
            ->where('ads.status', AdStatus::ACTIVE->value)
            ->whereNull('ads.deleted_at')
            ->groupBy('ads.user_id')
            ->havingRaw('count(*) >= 2')
            ->orderBy('ads.user_id')
            ->limit($count)
            ->selectRaw('ads.user_id as user_id, min(ads.id) as draft_ad, max(ads.id) as thread_ad')
            ->get();
    }

    private function clearPreviousRun(): void
    {
        DB::table('personal_access_tokens')->where('name', self::TOKEN_NAME)->delete();
    }

    /**
     * Member n starts a conversation about the listing of member n + 1, who is its seller.
     *
     * @param Collection<int, object{user_id: string, draft_ad: string, thread_ad: string}> $members
     * @return array<string, string> conversation id by buyer id
     */
    private function writeConversations(Collection $members): array
    {
        $now = now();
        $conversations = [];
        $participants = [];
        $byBuyer = [];

        foreach ($members->values() as $index => $buyer) {
            $seller = $members[($index + 1) % $members->count()];
            $id = strtolower((string) Str::ulid());
            $byBuyer[$buyer->user_id] = $id;
            $conversations[] = [
                'id' => $id,
                'ad_id' => $seller->thread_ad,
                'buyer_id' => $buyer->user_id,
                'seller_id' => $seller->user_id,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            foreach ([$buyer->user_id, $seller->user_id] as $userId) {
                $participants[] = ['conversation_id' => $id, 'user_id' => $userId, 'conversation_created_at' => $now, 'unread_count' => 0];
            }
        }

        DB::table('conversations')->insert($conversations);
        DB::table('conversation_participants')->insert($participants);

        return $byBuyer;
    }

    /**
     * @param Collection<int, object{user_id: string, draft_ad: string, thread_ad: string}> $members
     */
    private function makeDrafts(Collection $members): void
    {
        $drafts = $members->pluck('draft_ad')->all();

        DB::table('media')->where('model_type', (new Ad)->getMorphClass())->whereIn('model_id', $drafts)->delete();
        DB::table('ads')->whereIn('id', $drafts)->update(['status' => AdStatus::DRAFT->value]);
    }

    /**
     * @param Collection<int, object{user_id: string, draft_ad: string, thread_ad: string}> $members
     * @param array<string, string> $conversations
     * @return list<array{token: string, user_id: string, conversation_id: string, ad_id: string}>
     */
    private function rows(Collection $members, array $conversations): array
    {
        $users = User::query()->whereIn('id', $members->pluck('user_id')->all())->get()->keyBy('id');

        return $members->map(fn (object $member): array => [
            'token' => $users[$member->user_id]->createToken(self::TOKEN_NAME)->plainTextToken,
            'user_id' => $member->user_id,
            'conversation_id' => $conversations[$member->user_id],
            'ad_id' => $member->draft_ad,
        ])->values()->all();
    }
}
