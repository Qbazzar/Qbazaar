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
    /**
     * Only a device that identified itself with a client-held id can be
     * trusted; the server-side fallback hash is guessable from the network
     * and the UA, so a match on it proves nothing.
     */
    public function isTrusted(User $user, DeviceContext $device): bool
    {
        if (! $device->stable) {
            return false;
        }

        return TrustedDevice::query()
            ->where('user_id', $user->id)
            ->where('device_hash', $device->hash)
            ->where('last_used_at', '>=', $this->cutoff())
            ->exists();
    }

    /**
     * Records the device as trusted (or refreshes its last use). A device
     * whose trust had already lapsed counts as new again.
     */
    public function trust(User $user, DeviceContext $device): TrustOutcome
    {
        // With the check on, a hash that isTrusted() ignores is not worth a row.
        if (! $device->stable && config('qbazaar.auth.new_device_check.enabled')) {
            return new TrustOutcome(null, true);
        }

        $trusted = TrustedDevice::query()->firstOrCreate(
            ['user_id' => $user->id, 'device_hash' => $device->hash],
            ['label' => $device->label, 'last_ip' => $device->ip, 'last_used_at' => Carbon::now()],
        );

        $isNew = $trusted->wasRecentlyCreated || $trusted->last_used_at < $this->cutoff();

        if (! $trusted->wasRecentlyCreated) {
            $trusted->forceFill([
                'label' => $device->label,
                'last_ip' => $device->ip,
                'last_used_at' => Carbon::now(),
            ])->save();
        }

        return new TrustOutcome((string) $trusted->id, $isNew);
    }

    /**
     * Keeps a long-lived session's trusted device from lapsing while it is in
     * use. Touched at most once a day so refreshes stay cheap.
     */
    public function touch(string $deviceId): void
    {
        TrustedDevice::query()
            ->whereKey($deviceId)
            ->where('last_used_at', '<', Carbon::now()->subDay())
            ->update(['last_used_at' => Carbon::now()]);
    }

    /**
     * A session the user ended from the sessions list ("not me") also loses
     * its trust, otherwise whoever held it could sign straight back in with
     * the password and skip the code check.
     */
    public function forgetDeviceOfSession(User $user, PersonalAccessToken $session): void
    {
        $ids = RefreshToken::query()
            ->where('personal_access_token_id', $session->getKey())
            ->whereNotNull('trusted_device_id')
            ->pluck('trusted_device_id');

        TrustedDevice::query()
            ->where('user_id', $user->id)
            ->whereIn('id', $ids)
            ->delete();
    }

    /**
     * Every device loses its trust: after a password reset, a deactivation or
     * a deletion request nobody should be waved through on an earlier proof.
     */
    public function forgetAll(User $user): void
    {
        TrustedDevice::query()->where('user_id', $user->id)->delete();
    }

    private function cutoff(): Carbon
    {
        return Carbon::now()->subDays((int) config('qbazaar.auth.new_device_check.trusted_device_days'));
    }
}
