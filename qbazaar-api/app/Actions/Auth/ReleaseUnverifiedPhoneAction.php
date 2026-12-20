<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;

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
        return User::query()
            ->withTrashed()
            ->where('phone', $phone)
            ->where('phone_verified', false)
            ->when($exceptUserId !== null, fn ($query) => $query->whereKeyNot($exceptUserId))
            ->update(['phone' => null]);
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
