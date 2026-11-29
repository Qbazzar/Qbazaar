<?php

declare(strict_types=1);

namespace App\Services\Push;

use App\Models\DeviceToken;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Kreait\Firebase\Exception\Messaging\ApiConnectionFailed;
use Kreait\Firebase\Exception\Messaging\QuotaExceeded;
use Kreait\Firebase\Exception\Messaging\ServerError;
use Kreait\Firebase\Exception\Messaging\ServerUnavailable;
use Throwable;

/**
 * Turns an exception a provider send threw into an outcome for the devices
 * it covered. Only a network or provider-side failure is worth a retry; a
 * bad signing key, missing credentials or a malformed request would fail the
 * same way every time, so those are logged once and never queued again.
 */
final class PushFailure
{
    /**
     * @param Collection<int, DeviceToken> $devices the devices the failed call covered
     */
    public static function outcome(Collection $devices, Throwable $error): PushOutcome
    {
        if (self::isTransient($error)) {
            return new PushOutcome(retryTokenIds: array_values($devices->map(fn (DeviceToken $device): string => $device->id)->all()), sent: $devices->count());
        }

        return new PushOutcome(sent: $devices->count(), rejected: $devices->count(), failureClasses: [$error::class]);
    }

    public static function isTransient(Throwable $error): bool
    {
        return $error instanceof ApiConnectionFailed
            || $error instanceof QuotaExceeded
            || $error instanceof ServerError
            || $error instanceof ServerUnavailable
            || $error instanceof ConnectionException
            || $error instanceof ConnectException;
    }
}
