<?php

declare(strict_types=1);

namespace App\Services\Demo;

use App\Models\Review;
use App\Models\User;
use App\Services\Account\AccountEraser;
use App\Services\Catalog\CatalogCache;
use Closure;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Removes everything that belongs to demo users, decided row by row by
 * ownership (see DemoDataScope). Rows that would survive their user as
 * orphans (orders, settlements, ledger, polymorphic reports) go first, then
 * each user is erased through AccountEraser, which also removes ads, their
 * photos and search documents.
 */
class DemoDataPurger
{
    private const int CHUNK = 100;

    public function __construct(
        private readonly DemoDataScope $scope,
        private readonly DemoLedgerPurger $ledger,
        private readonly DemoAccountProvisioner $accounts,
        private readonly AccountEraser $eraser,
        private readonly CatalogCache $catalog,
    ) {}

    /** @return array<string, int> rows per table that belong to demo users */
    public function counts(): array
    {
        $s = $this->scope;
        $users = $s->userIds();

        return [
            'users' => $users->count(),
            'ads' => $s->adIds()->count(),
            'media' => $s->media()->count(),
            'offers' => $s->offerIds()->count(),
            'purchase_requests' => $s->purchaseRequestIds()->count(),
            'orders' => $s->orderIds()->count(),
            'deal_status_changes' => $s->dealStatusChanges()->count(),
            'reviews' => $s->reviews()->count(),
            'ledger_transactions' => count($this->ledger->transactionIds()),
            'ledger_accounts' => $this->ledger->accountCount(),
            'ad_promotions' => $s->promotionIds()->count(),
            'commission_settlements' => $s->settlementIds()->count(),
            'withdrawals' => $s->withdrawalIds()->count(),
            'bank_accounts' => $s->ownedBy('bank_accounts')->count(),
            'business_profiles' => $s->ownedBy('business_profiles')->count(),
            'business_applications' => $s->ownedBy('business_applications')->count(),
            'conversations' => $s->conversationIds()->count(),
            'messages' => $s->messageIds()->count(),
            'reports' => $s->reports()->count(),
            'moderation_sanctions' => $s->sanctions()->count(),
            'support_tickets' => $s->supportTickets()->count(),
            'support_replies' => $s->supportReplies()->count(),
            'favorites' => $s->ownedBy('favorites')->count(),
            'follows' => $s->ownedBy('follows', 'follower_id')->count(),
            'saved_searches' => $s->ownedBy('saved_searches')->count(),
            'recently_viewed' => $s->ownedBy('recently_viewed')->count(),
            'home_section_items' => DB::table('home_section_items')->whereIn('ad_id', $s->adIds())->count(),
        ];
    }

    /**
     * Everything that can stop a run, checked before anything is deleted.
     *
     * @throws DemoPurgeAborted
     */
    public function preflight(): void
    {
        $this->scope->assertKeepable();
        $this->scope->assertSafe();
        $this->ledger->assertClosed();
    }

    /**
     * Selected rows that also involve someone who is not a demo user, so the
     * operator sees what a real member loses before the real run.
     *
     * @return array<string, int>
     */
    public function sharedWithRealUsers(): array
    {
        $s = $this->scope;
        $demo = $s->userIds();
        $notDemo = fn (string ...$columns): Closure => function (Builder $query) use ($columns, $demo): void {
            foreach ($columns as $column) {
                $query->orWhereNotIn($column, $demo);
            }
        };
        $sharedConversations = DB::table('conversations')->select('id')->whereIn('id', $s->conversationIds())->where($notDemo('buyer_id', 'seller_id'));

        return [
            'orders' => DB::table('orders')->whereIn('id', $s->orderIds())->where($notDemo('buyer_id', 'seller_id'))->count(),
            'conversations' => $sharedConversations->count(),
            'messages' => DB::table('messages')->whereIn('id', $s->messageIds())
                ->where(fn (Builder $query) => $query->whereNotIn('sender_id', $demo)->orWhereIn('conversation_id', $sharedConversations))->count(),
            'offers' => DB::table('offers')->whereIn('id', $s->offerIds())->where($notDemo('buyer_id', 'seller_id'))->count(),
            'reviews' => $s->reviews()->where($notDemo('reviewer_id', 'seller_id'))->count(),
            'reports' => $s->reports()->whereNotIn('reporter_id', $demo)->count(),
            'ledger_entries' => $this->ledger->entriesOfRealUsers(),
        ];
    }

    /**
     * @param callable(string): void $report progress lines
     * @return array<string, string> user id => failure message
     */
    public function purge(callable $report): array
    {
        $this->preflight();
        $this->stopSearchQueue();

        // Orphan-prone rows first and the six sign-in accounts through the same
        // selection as everyone else: once a user is gone nothing can find its rows.
        $this->removeOrphanProne();
        $report('Orders, ledger, settlements, reports and messages removed');

        $failures = $this->eraseUsers($report);

        // The six are erased by now; this clears their list and switches the login box off.
        // After a failure remove() would retry the erase and could hide the failure report.
        if ($failures === []) {
            $this->accounts->remove();
            $report('Sign-in demo list cleared, box switched off');
        } else {
            $report('Sign-in demo list and box left as they are for the re-run');
        }

        $this->catalog->taxonomyChanged();
        $report('Catalogue, home and seller caches flushed');

        return $failures;
    }

    private function removeOrphanProne(): void
    {
        $s = $this->scope;
        $sellers = $s->reviewsOfOrders()->whereNotIn('seller_id', $s->userIds())->distinct()->pluck('seller_id')->all();

        // Ledger rows reference orders and settlements, so they go before those.
        $this->ledger->purge();

        $s->dealStatusChanges()->delete();
        $s->reviewsOfOrders()->delete();
        Review::recalculate(...array_map('strval', $sellers));
        DB::table('orders')->whereIn('id', $s->orderIds())->delete();
        DB::table('ad_promotions')->whereIn('id', $s->promotionIds())->delete();
        $this->deleteEach($s->settlements());
        DB::table('withdrawals')->whereIn('id', $s->withdrawalIds())->delete();
        $s->reports()->delete();
        $s->sanctions()->delete();
        $this->deleteEach($s->messages());
        $this->deleteEach($s->businessApplications());
        DB::table('conversations')->whereIn('id', $s->conversationIds())->delete();
        $s->supportReplies()->delete();
        $s->supportTickets()->delete();
    }

    /**
     * Models are deleted one by one so the media library removes their files.
     *
     * @template TModel of Model
     *
     * @param EloquentBuilder<TModel> $query
     */
    private function deleteEach(EloquentBuilder $query): void
    {
        $query->lazyById(self::CHUNK)->each(fn (Model $model) => $model->delete());
    }

    /** @return array<string, string> */
    private function eraseUsers(callable $report): array
    {
        $failures = [];
        $total = $this->scope->users()->count();
        $done = 0;

        $this->scope->users()->with('media')->lazyById(self::CHUNK)->each(function (User $user) use (&$failures, &$done, $total, $report): void {
            try {
                DB::transaction(fn () => $this->eraser->erase($user));
            } catch (Throwable $failure) {
                $failures[(string) $user->id] = $failure->getMessage();
            }

            $report(sprintf('Users erased: %d / %d', ++$done, $total));
        });

        return $failures;
    }

    /** Search removals run inline so the index is clean when the command ends. */
    private function stopSearchQueue(): void
    {
        if (config('scout.driver') === 'meilisearch') {
            config(['scout.queue' => false]);
        }
    }
}
