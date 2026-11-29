<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Enums\DevicePlatform;
use App\Models\DeviceToken;
use App\Models\User;
use App\Services\Auth\RefreshTokenService;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Registers (or refreshes) a push token for the caller's device.
 *
 * Ownership is keyed on the TOKEN, not the (user, token) pair: a token
 * identifies a physical browser/device, and the device belongs to whoever
 * logged in last, so re-registering re-points the row instead of
 * duplicating it. The row also follows the session that registered it, so
 * signing that session out stops its pushes.
 */
class RegisterDeviceTokenAction
{
    public function __construct(private readonly RefreshTokenService $refreshTokens) {}

    public function execute(User $user, string $token, DevicePlatform $platform, ?PersonalAccessToken $accessToken): DeviceToken
    {
        return DeviceToken::query()->updateOrCreate(
            ['token' => $token],
            [
                'user_id' => $user->id,
                'refresh_token_id' => $this->refreshTokens->liveIdForAccessToken($accessToken),
                'platform' => $platform,
                'last_used_at' => now(),
            ],
        );
    }
}
