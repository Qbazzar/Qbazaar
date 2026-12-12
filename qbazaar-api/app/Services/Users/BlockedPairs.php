<?php

declare(strict_types=1);

namespace App\Services\Users;

use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Models\Ad;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Blocks are mutual and total: when A blocks B, neither sees the other's
 * profile or ads and neither can open a purchase request or an order with
 * the other. This is the one place that answers "who is paired with this
 * user by a block", in either direction.
 *
 * The id list of each user is cached and dropped for both users whenever a
 * block is made or lifted, so the hot paths (search filter, listings) read
 * one cache entry rather than the table.
 */
class BlockedPairs
{
    /** Upper bound on the ids sent to the search filter; a user with more blocks than this is an abuse case. */
    public const int MAX_IDS = 300;

    private const int TTL_SECONDS = 3600;

    /**
     * Ids of every user who blocked `$user` or is blocked by them.
     *
     * @return list<string>
     */
    public function idsFor(User $user): array
    {
        /** @var list<string> $ids */
        $ids = Cache::remember(self::key($user->id), self::TTL_SECONDS, fn (): array => $this->load($user->id));

        return $ids;
    }

    /**
     * Ids to keep out of a viewer's lists; nothing for a guest.
     *
     * @return list<string>
     */
    public function hiddenFrom(?User $viewer): array
    {
        return $viewer === null ? [] : array_slice($this->idsFor($viewer), 0, self::MAX_IDS);
    }

    /**
     * The search/list parameter that keeps a viewer's blocked pairs out of the
     * results; empty for guests and for viewers without blocks, so the common
     * query stays exactly as cheap as before.
     *
     * @return array{exclude_seller_ids?: list<string>}
     */
    public function searchExclusion(?User $viewer): array
    {
        $hidden = $this->hiddenFrom($viewer);

        return $hidden === [] ? [] : ['exclude_seller_ids' => $hidden];
    }

    /**
     * A page that shows one user's profile or ads: refused as "not found"
     * when the viewer is paired with that user by a block.
     */
    public function hides(?User $viewer, string $ownerId): bool
    {
        return $viewer !== null && $viewer->id !== $ownerId && $this->areBlocked($viewer, $ownerId);
    }

    public function areBlocked(User $user, string $otherId): bool
    {
        return in_array($otherId, $this->idsFor($user), true);
    }

    /**
     * @throws DomainException USER_BLOCKED when either has blocked the other
     */
    public function ensureNotBlocked(User $actor, string $otherId): void
    {
        if ($this->areBlocked($actor, $otherId)) {
            throw new DomainException(ErrorCode::USER_BLOCKED);
        }
    }

    /**
     * Drops the cached lists of both users of a pair.
     */
    public function forget(string $userId, string $otherId): void
    {
        // A new version moves readers to a new key. A reader that loaded the old rows just before the
        // commit can only write them under the old key, which nobody reads again.
        Cache::forever(self::versionKey($userId), (string) Str::ulid());
        Cache::forever(self::versionKey($otherId), (string) Str::ulid());
    }

    /**
     * Ad cards that belong to a user the viewer is paired with are removed.
     * One query for the whole page, and none when the viewer has no blocks.
     *
     * @param list<array<string, mixed>> $cards serialised ads, each with an `id`
     * @return list<array<string, mixed>>
     */
    public function withoutBlockedSellers(?User $viewer, array $cards): array
    {
        $hidden = $this->hiddenFrom($viewer);

        if ($hidden === [] || $cards === []) {
            return $cards;
        }

        $blockedAdIds = Ad::query()
            ->whereIn('id', array_map(static fn (array $card): string => (string) $card['id'], $cards))
            ->whereIn('user_id', $hidden)
            ->pluck('id')
            ->all();

        return array_values(array_filter($cards, static fn (array $card): bool => ! in_array((string) $card['id'], $blockedAdIds, true)));
    }

    /** @return list<string> */
    private function load(string $userId): array
    {
        $blockedByMe = DB::table('user_blocks')->where('blocker_id', $userId)->select('blocked_id as other');
        $blockingMe = DB::table('user_blocks')->where('blocked_id', $userId)->select('blocker_id as other');

        /** @var list<string> $ids */
        $ids = $blockedByMe->union($blockingMe)->pluck('other')->map(static fn (mixed $id): string => (string) $id)->all();
        // Sorted, so the same pair always builds the same cache keys downstream.
        sort($ids);

        return $ids;
    }

    private static function key(string $userId): string
    {
        return 'blocks.pair.v2.' . $userId . '.' . Cache::get(self::versionKey($userId), '0');
    }

    private static function versionKey(string $userId): string
    {
        return 'blocks.pair.version.' . $userId;
    }
}
