<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\RefreshToken;
use App\Models\TrustedDevice;
use App\Models\User;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken;

class TrustedDeviceService
{
    public function isTrusted(User $user, DeviceContext $device): bool
    {
        return TrustedDevice::query()
            ->where('user_id', $user->id)
            ->where('device_hash', $device->hash)
            ->where('last_used_at', '>=', Carbon::now()->subDays((int) config('qbazaar.auth.new_device_check.trusted_device_days')))
            ->exists();
    }

    /**
     * Records the device as trusted (or refreshes its last use).
     *
     * @return bool true when the device was not trusted before
     */
    public function trust(User $user, DeviceContext $device): bool
    {
        $trusted = TrustedDevice::query()->firstOrCreate(
            ['user_id' => $user->id, 'device_hash' => $device->hash],
            ['label' => $device->label, 'last_ip' => $device->ip, 'last_used_at' => Carbon::now()],
        );

        if (! $trusted->wasRecentlyCreated) {
            $trusted->forceFill([
                'label' => $device->label,
                'last_ip' => $device->ip,
                'last_used_at' => Carbon::now(),
            ])->save();
        }

        return $trusted->wasRecentlyCreated;
    }

    /**
     * A session the user ended from the sessions list ("not me") also loses
     * its trust, otherwise whoever held it could sign straight back in with
     * the password and skip the SMS check.
     */
    public function forgetDeviceOfSession(User $user, PersonalAccessToken $session): void
    {
        $hashes = RefreshToken::query()
            ->where('personal_access_token_id', $session->getKey())
            ->whereNotNull('device_fingerprint')
            ->pluck('device_fingerprint');

        TrustedDevice::query()
            ->where('user_id', $user->id)
            ->whereIn('device_hash', $hashes)
            ->delete();
    }
}
