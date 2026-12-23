<?php

declare(strict_types=1);

namespace App\Services\Admin\Users;

use App\Enums\AccountType;
use App\Models\User;
use App\Support\Admin\SearchTerm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * The query-string filters the dashboard cards deep-link into on the users
 * list. Every value is whitelisted; anything else is ignored, never an error.
 * account_type uses users_directory_idx and active uses users_last_login_at_idx.
 */
final class UserListFilters
{
    private const int ACTIVE_DAYS = 7;

    private const string QATAR_PREFIX = '+974';

    /** audience=members leaves staff out, like the dashboard's user cards. */
    public const string MEMBERS = 'members';

    /**
     * @param Builder<User> $query
     * @return Builder<User>
     */
    public function apply(Builder $query, Request $request): Builder
    {
        $accountType = AccountType::tryFrom($request->string('account_type')->toString());

        return $query
            ->when($request->string('audience')->toString() === self::MEMBERS, fn (Builder $q) => $q->withoutStaff())
            ->when($accountType, fn (Builder $q, AccountType $type) => $q->where('account_type', $type->value))
            ->when($request->string('phone_verified')->toString() === '1', fn (Builder $q) => $q->where('phone_verified', true))
            ->when(
                $request->string('active')->toString() === (string) self::ACTIVE_DAYS,
                fn (Builder $q) => $q->where('last_login_at', '>=', now()->subDays(self::ACTIVE_DAYS)),
            );
    }

    /**
     * Emails and phones match from their first character, so they read one
     * range of their unique index; only a name may match anywhere in it.
     *
     * @param Builder<User> $query
     * @return Builder<User>
     */
    public function search(Builder $query, SearchTerm $term): Builder
    {
        if ($term->isEmail()) {
            return $query->where('email', 'like', $term->prefix());
        }

        if ($term->isPhone()) {
            $digits = $term->phoneDigits();

            return $query->where(fn (Builder $phone) => $phone
                ->where('phone', 'like', '+' . $digits . '%')
                ->orWhere('phone', 'like', self::QATAR_PREFIX . $digits . '%'));
        }

        return $query->where(fn (Builder $match) => $match
            ->where('full_name', 'like', $term->contains())
            ->orWhere('email', 'like', $term->prefix()));
    }
}
