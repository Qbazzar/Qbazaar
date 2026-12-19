<?php

declare(strict_types=1);

namespace App\Services\Demo;

use App\Models\Ad;
use App\Models\BusinessApplication;
use App\Models\CommissionSettlement;
use App\Models\Message;
use App\Models\User;
use Database\Seeders\Demo\DemoOptions;
use Database\Seeders\LoadTest\LoadFixtureIds;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Says what counts as demo data. Every selection is derived from the demo
 * users by ownership, never from "all rows of a table", and is returned as a
 * fresh query so it can be counted, used as a sub-select or deleted from.
 */
class DemoDataScope
{
    /** Only these e-mail domains mark a user as fake besides the is_demo flag. */
    public const array DOMAINS = [DemoOptions::EMAIL_DOMAIN, LoadFixtureIds::EMAIL_DOMAIN];

    /** A real person's account: the one that must stay whatever happens. */
    private const string SUPER_ADMIN_ROLE = 'super_admin';

    /** @var list<string> lower-case e-mails the operator asked to keep */
    private array $kept = [];

    /** @param list<string> $emails */
    public function keep(array $emails): void
    {
        $this->kept = array_values(array_unique(array_filter(array_map(fn (string $email): string => strtolower(trim($email)), $emails))));
    }

    /**
     * Kept users must exist and be real (is_demo = 0): the flag is for a real
     * account that merely sits on a demo address.
     *
     * @return list<string> the kept e-mails
     * @throws DemoPurgeAborted
     */
    public function assertKeepable(): array
    {
        foreach ($this->kept as $email) {
            $user = User::withTrashed()->whereRaw('LOWER(email) = ?', [$email])->first();

            if ($user === null) {
                throw new DemoPurgeAborted("--keep: no user has the address {$email}; nothing was deleted.");
            }

            if ($user->is_demo) {
                throw new DemoPurgeAborted("--keep: {$email} is a sign-in demo account (is_demo) and cannot be kept; nothing was deleted.");
            }
        }

        return $this->kept;
    }

    public function userIds(): QueryBuilder
    {
        $query = DB::table('users')->select('id')->where(fn (QueryBuilder $group) => $this->matchDemo($group));
        $this->withoutKept($query);

        return $query;
    }

    /** @return Builder<User> */
    public function users(): Builder
    {
        $query = User::withTrashed()->where(fn ($group) => $this->matchDemo($group));
        $this->withoutKept($query);

        return $query;
    }

    /** @param QueryBuilder|Builder<User> $query */
    private function withoutKept(QueryBuilder|Builder $query): void
    {
        if ($this->kept !== []) {
            $query->whereRaw('LOWER(email) NOT IN (' . implode(', ', array_fill(0, count($this->kept), '?')) . ')', $this->kept);
        }
    }

    /** @return array<string, int> demo users by kind */
    public function userKinds(): array
    {
        $demoDomain = fn ($query, string $domain) => $query->where('email', 'like', '%@' . $domain);

        return [
            'sign-in demo accounts' => $this->users()->where('is_demo', true)->count(),
            'demo members' => $this->users()->where('is_demo', false)->whereDoesntHave('roles')
                ->where(fn ($query) => $demoDomain($query, DemoOptions::EMAIL_DOMAIN))->count(),
            'demo staff' => $this->users()->where('is_demo', false)->whereHas('roles')
                ->where(fn ($query) => $demoDomain($query, DemoOptions::EMAIL_DOMAIN))->count(),
            'load-test fixtures' => $this->users()->where('is_demo', false)
                ->where(fn ($query) => $demoDomain($query, LoadFixtureIds::EMAIL_DOMAIN))->count(),
        ];
    }

    /**
     * Defence in depth: the selection is built to exclude real people, and is
     * checked again row by row, and must leave a real super admin behind.
     *
     * @throws DemoPurgeAborted
     */
    public function assertSafe(): void
    {
        $this->users()->lazyById(200)->each(function (User $user): void {
            if (! $user->is_demo && ! $this->onDemoDomain($user->email)) {
                throw new DemoPurgeAborted("Refusing to continue: {$user->id} looks like a real account.");
            }
        });

        $realAdmin = User::query()->whereHas('roles', fn ($roles) => $roles->where('name', self::SUPER_ADMIN_ROLE))->whereNotIn('users.id', $this->userIds())->exists();

        if (! $realAdmin && $this->users()->exists()) {
            throw new DemoPurgeAborted('Refusing to continue: no real super admin would be left.');
        }
    }

    private function onDemoDomain(string $email): bool
    {
        $email = strtolower($email);

        foreach (self::DOMAINS as $domain) {
            if (str_ends_with($email, '@' . $domain)) {
                return true;
            }
        }

        return false;
    }

    /** @param QueryBuilder|Builder<User> $query */
    private function matchDemo(QueryBuilder|Builder $query): void
    {
        $query->where('is_demo', true);

        foreach (self::DOMAINS as $domain) {
            $query->orWhere('email', 'like', '%@' . $domain);
        }
    }

    public function adIds(): QueryBuilder
    {
        return DB::table('ads')->select('id')->whereIn('user_id', $this->userIds());
    }

    /** @return Builder<Ad> */
    public function ads(): Builder
    {
        return Ad::withTrashed()->whereIn('user_id', $this->userIds());
    }

    public function conversationIds(): QueryBuilder
    {
        return $this->involving('conversations');
    }

    public function offerIds(): QueryBuilder
    {
        return $this->involving('offers');
    }

    public function purchaseRequestIds(): QueryBuilder
    {
        return $this->involving('purchase_requests');
    }

    public function orderIds(): QueryBuilder
    {
        return DB::table('orders')->select('id')->where(fn (QueryBuilder $query) => $query
            ->whereIn('buyer_id', $this->userIds())
            ->orWhereIn('seller_id', $this->userIds())
            ->orWhereIn('ad_id', $this->adIds()));
    }

    public function promotionIds(): QueryBuilder
    {
        return DB::table('ad_promotions')->select('id')->where(fn (QueryBuilder $query) => $query
            ->whereIn('user_id', $this->userIds())
            ->orWhereIn('ad_id', $this->adIds()));
    }

    public function settlementIds(): QueryBuilder
    {
        return DB::table('commission_settlements')->select('id')->whereIn('user_id', $this->userIds());
    }

    public function withdrawalIds(): QueryBuilder
    {
        return DB::table('withdrawals')->select('id')->whereIn('user_id', $this->userIds());
    }

    public function messageIds(): QueryBuilder
    {
        return DB::table('messages')->select('id')->where(fn (QueryBuilder $query) => $query
            ->whereIn('sender_id', $this->userIds())
            ->orWhereIn('conversation_id', $this->conversationIds()));
    }

    /** @return Builder<Message> */
    public function messages(): Builder
    {
        return Message::query()->whereIn('id', $this->messageIds());
    }

    /** @return Builder<CommissionSettlement> */
    public function settlements(): Builder
    {
        return CommissionSettlement::query()->whereIn('id', $this->settlementIds());
    }

    /** @return Builder<BusinessApplication> */
    public function businessApplications(): Builder
    {
        return BusinessApplication::query()->whereIn('user_id', $this->userIds());
    }

    /** Reports have no foreign key to what they point at, so match the target by type. */
    public function reports(): QueryBuilder
    {
        return DB::table('reports')->where(fn (QueryBuilder $query) => $query
            ->whereIn('reporter_id', $this->userIds())
            ->orWhere(fn (QueryBuilder $target) => $target->where('target_type', 'user')->whereIn('target_id', $this->userIds()))
            ->orWhere(fn (QueryBuilder $target) => $target->where('target_type', 'ad')->whereIn('target_id', $this->adIds()))
            ->orWhere(fn (QueryBuilder $target) => $target->where('target_type', 'conversation')->whereIn('target_id', $this->conversationIds()))
            ->orWhere(fn (QueryBuilder $target) => $target->where('target_type', 'message')->whereIn('target_id', $this->messageIds())));
    }

    public function sanctions(): QueryBuilder
    {
        return DB::table('moderation_sanctions')->where(fn (QueryBuilder $query) => $query
            ->orWhere(fn (QueryBuilder $subject) => $subject->where('subject_type', 'user')->whereIn('subject_id', $this->userIds()))
            ->orWhere(fn (QueryBuilder $subject) => $subject->where('subject_type', 'ad')->whereIn('subject_id', $this->adIds())));
    }

    public function dealStatusChanges(): QueryBuilder
    {
        return DB::table('deal_status_changes')->where(fn (QueryBuilder $query) => $query
            ->orWhere(fn (QueryBuilder $row) => $row->where('subject_type', 'order')->whereIn('subject_id', $this->orderIds()))
            ->orWhere(fn (QueryBuilder $row) => $row->where('subject_type', 'offer')->whereIn('subject_id', $this->offerIds()))
            ->orWhere(fn (QueryBuilder $row) => $row->where('subject_type', 'purchase_request')->whereIn('subject_id', $this->purchaseRequestIds())));
    }

    /** Every review that goes: tied to a demo order, written by or about a demo user, or on a demo ad. */
    public function reviews(): QueryBuilder
    {
        return DB::table('reviews')->where(fn (QueryBuilder $query) => $query
            ->whereIn('order_id', $this->orderIds())
            ->orWhereIn('reviewer_id', $this->userIds())
            ->orWhereIn('seller_id', $this->userIds())
            ->orWhereIn('ad_id', $this->adIds()));
    }

    public function reviewsOfOrders(): QueryBuilder
    {
        return DB::table('reviews')->whereIn('order_id', $this->orderIds());
    }

    /** Tickets by demo users, plus guest tickets sent from a demo address. */
    public function supportTickets(): QueryBuilder
    {
        return DB::table('support_tickets')->where(function (QueryBuilder $query): void {
            $query->whereIn('user_id', $this->userIds());

            foreach (self::DOMAINS as $domain) {
                $query->orWhere('email', 'like', '%@' . $domain);
            }
        });
    }

    public function supportReplies(): QueryBuilder
    {
        return DB::table('support_replies')->where(fn (QueryBuilder $query) => $query
            ->whereIn('author_id', $this->userIds())
            ->orWhereIn('ticket_id', $this->supportTickets()->select('id')));
    }

    /** Anything of the demo users that hangs on the user row and goes with it. */
    public function ownedBy(string $table, string $column = 'user_id'): QueryBuilder
    {
        return DB::table($table)->whereIn($column, $this->userIds());
    }

    /** Media rows of the demo users' ads, messages, settlements, applications and profiles. */
    public function media(): QueryBuilder
    {
        $owners = [
            User::class => $this->userIds(),
            Ad::class => $this->adIds(),
            Message::class => $this->messageIds(),
            CommissionSettlement::class => $this->settlementIds(),
            BusinessApplication::class => $this->businessApplications()->select('id')->toBase(),
        ];

        return DB::table('media')->where(function (QueryBuilder $query) use ($owners): void {
            foreach ($owners as $type => $ids) {
                $query->orWhere(fn (QueryBuilder $owner) => $owner->where('model_type', $type)->whereIn('model_id', $ids));
            }
        });
    }

    private function involving(string $table): QueryBuilder
    {
        return DB::table($table)->select('id')->where(fn (QueryBuilder $query) => $query
            ->whereIn('buyer_id', $this->userIds())
            ->orWhereIn('seller_id', $this->userIds()));
    }
}
