<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Models\User;
use App\Services\Users\BlockedPairs;
use Illuminate\Support\Facades\DB;

/**
 * Removes the (blocker → blocked) pivot row. Silent on miss so DELETE
 * stays idempotent for clients that retry on network errors.
 */
class UnblockUserAction
{
    public function __construct(private readonly BlockedPairs $pairs) {}

    public function execute(User $blocker, User $blocked): void
    {
        DB::table('user_blocks')
            ->where('blocker_id', $blocker->id)
            ->where('blocked_id', $blocked->id)
            ->delete();

        $this->pairs->forget($blocker->id, $blocked->id);
    }
}
