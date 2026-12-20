<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\OtpCode;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * A phone number only belongs to an account once someone proved it with a
 * code. Until then another account may claim it: the earlier, unverified
 * holder loses the number (and keeps everything else), so a number that was
 * typed in by the wrong person never blocks the one who really owns it.
 */
class ReleaseUnverifiedPhoneAction
{
    /**
     * @return int how many accounts lost the number
     */
    public function execute(string $phone, string|int|null $exceptUserId = null): int
    {
        return DB::transaction(function () use ($phone, $exceptUserId): int {
            $released = User::query()
                ->withTrashed()
                ->where('phone', $phone)
                ->where('phone_verified', false)
                ->when($exceptUserId !== null, fn ($query) => $query->whereKeyNot($exceptUserId))
                ->update(['phone' => null]);

            // A code sent while the old holder had the number must not verify the new one.
            if ($released > 0) {
                OtpCode::query()->where('recipient', $phone)->delete();
            }

            return $released;
        });
    }

    public function isVerifiedElsewhere(string $phone, string|int|null $exceptUserId = null): bool
    {
        return User::query()
            ->withTrashed()
            ->where('phone', $phone)
            ->where('phone_verified', true)
            ->when($exceptUserId !== null, fn ($query) => $query->whereKeyNot($exceptUserId))
            ->exists();
    }
}
