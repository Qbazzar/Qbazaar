<?php

declare(strict_types=1);

namespace App\Services\Push;

use App\Enums\DevicePlatform;
use App\Jobs\Notifications\RetryPushDeliveryJob;
use App\Models\DeviceToken;
use App\Services\Push\Apns\ApnsPushSender;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends one push to every live device of one user: web and Android over
 * FCM, iOS straight to APNs.
 *
 * Runs inside the notification's queued job. The user's devices are read in
 * one query, dead tokens are pruned in one delete, and devices that hit a
 * transient error (429, 5xx, timeouts) are retried alone by a delayed job,
 * so a device that already got the push never gets it twice.
 *
 * A provider without credentials is skipped with one info line per send,
 * never an error, and the other provider still delivers.
 */
class PushDispatcher
{
    /** Seconds before each retry of the devices a transient error missed. */
    public const array RETRY_DELAYS = [10, 60, 300, 900];

    public function __construct(
        private readonly PushConfiguration $configuration,
        private readonly FcmPushSender $fcm,
        private readonly ApnsPushSender $apns,
    ) {}

    public function sendToUser(string $userId, PushMessage $message): PushOutcome
    {
        return $this->deliver($userId, $this->devicesOf($userId), $message, attempt: 0);
    }

    /**
     * @param list<string> $deviceTokenIds
     */
    public function retry(string $userId, array $deviceTokenIds, PushMessage $message, int $attempt): PushOutcome
    {
        return $this->deliver($userId, $this->devicesOf($userId, $deviceTokenIds), $message, $attempt);
    }

    /**
     * @param list<string>|null $onlyIds
     * @return Collection<int, DeviceToken>
     */
    private function devicesOf(string $userId, ?array $onlyIds = null): Collection
    {
        return DeviceToken::query()
            ->where('user_id', $userId)
            ->when($onlyIds !== null, fn (Builder $query) => $query->whereKey($onlyIds))
            ->withLiveSession()
            ->get(['id', 'user_id', 'token', 'platform']);
    }

    /**
     * @param Collection<int, DeviceToken> $devices
     */
    private function deliver(string $userId, Collection $devices, PushMessage $message, int $attempt): PushOutcome
    {
        if ($devices->isEmpty()) {
            return new PushOutcome;
        }

        $isApple = fn (DeviceToken $device): bool => $device->platform === DevicePlatform::IOS;
        $apple = $devices->filter($isApple)->values();
        $firebase = $devices->reject($isApple)->values();

        $outcome = $this->sendThrough('fcm', $this->configuration->fcmConfigured(), $firebase, $userId, fn () => $this->fcm->send($firebase, $message))
            ->merge($this->sendThrough('apns', $this->configuration->apnsConfigured(), $apple, $userId, fn () => $this->apns->send($apple, $message)));

        $this->prune($userId, $outcome->deadTokenIds);
        $this->scheduleRetry($userId, $outcome->retryTokenIds, $message, $attempt);

        return $outcome;
    }

    /**
     * @param Collection<int, DeviceToken> $devices
     * @param callable(): PushOutcome $send
     */
    private function sendThrough(string $provider, bool $configured, Collection $devices, string $userId, callable $send): PushOutcome
    {
        if ($devices->isEmpty()) {
            return new PushOutcome;
        }

        if (! $configured) {
            Log::info('push.provider_not_configured', ['provider' => $provider, 'user_id' => $userId, 'devices' => $devices->count()]);

            return new PushOutcome;
        }

        try {
            $outcome = $send();
        } catch (Throwable $e) {
            $outcome = PushFailure::outcome($devices, $e);
        }

        if ($outcome->failureClasses !== []) {
            // Classes only: a provider message can echo a token or a credential.
            Log::warning('push.send_failed', ['provider' => $provider, 'user_id' => $userId, 'exceptions' => array_values(array_unique($outcome->failureClasses))]);
        }

        return $outcome;
    }

    /**
     * @param list<string> $ids
     */
    private function prune(string $userId, array $ids): void
    {
        if ($ids === []) {
            return;
        }

        DeviceToken::query()->whereKey($ids)->delete();

        Log::info('push.pruned_device_tokens', ['user_id' => $userId, 'device_token_ids' => $ids]);
    }

    /**
     * @param list<string> $ids
     */
    private function scheduleRetry(string $userId, array $ids, PushMessage $message, int $attempt): void
    {
        if ($ids === []) {
            return;
        }

        if ($attempt >= count(self::RETRY_DELAYS)) {
            Log::warning('push.gave_up', ['user_id' => $userId, 'devices' => count($ids)]);

            return;
        }

        RetryPushDeliveryJob::dispatch($userId, $ids, $message, $attempt + 1)
            ->delay(self::RETRY_DELAYS[$attempt]);
    }
}
