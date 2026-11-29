<?php

declare(strict_types=1);

namespace App\Services\Push;

use App\Enums\DevicePlatform;
use App\Models\DeviceToken;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Exception\Messaging\ApiConnectionFailed;
use Kreait\Firebase\Exception\Messaging\QuotaExceeded;
use Kreait\Firebase\Exception\Messaging\ServerError;
use Kreait\Firebase\Exception\Messaging\ServerUnavailable;
use Kreait\Firebase\Exception\MessagingException;
use Kreait\Firebase\Messaging\AndroidConfig;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\MessageTarget;
use Kreait\Firebase\Messaging\MulticastSendReport;
use Kreait\Firebase\Messaging\Notification;
use Throwable;

/**
 * Web and Android pushes over FCM HTTP v1 (kreait).
 *
 * Web stays data-only, exactly as it was before native push: with a
 * notification block the firebase web SDK auto-displays its own copy next to
 * the service worker's. Android gets a notification block, so the system
 * shows the push while the app is in the background or killed, plus the
 * data block the app routes a tap on.
 */
class FcmPushSender
{
    /** The notification channel the app creates (src/services/push/device.ts). */
    public const string ANDROID_CHANNEL_ID = 'default';

    /** FCM's multicast limit. */
    private const int TOKENS_PER_REQUEST = 500;

    public function __construct(private readonly Container $container) {}

    /**
     * @param Collection<int, DeviceToken> $tokens web and android tokens
     */
    public function send(Collection $tokens, PushMessage $message): PushOutcome
    {
        $outcome = new PushOutcome;

        if ($tokens->isEmpty()) {
            return $outcome;
        }

        try {
            // Resolved here, never earlier: building the client without credentials throws.
            $messaging = $this->container->make(Messaging::class);
        } catch (Throwable $e) {
            return PushFailure::outcome($tokens, $e);
        }

        foreach ($tokens->groupBy(fn (DeviceToken $token): string => $token->platform->value) as $platform => $group) {
            $cloudMessage = $platform === DevicePlatform::ANDROID->value
                ? $this->androidMessage($message)
                : $this->webMessage($message);

            foreach ($group->chunk(self::TOKENS_PER_REQUEST) as $chunk) {
                $chunkOutcome = $this->sendChunk($messaging, $cloudMessage, $chunk);
                $outcome = $outcome->merge($chunkOutcome);

                // The same credentials fail every later chunk too.
                if ($chunkOutcome->failureClasses !== []) {
                    return $outcome;
                }
            }
        }

        return $outcome;
    }

    /**
     * A failed chunk only affects its own devices: chunks that already went
     * out stay delivered and are never retried.
     *
     * @param Collection<int, DeviceToken> $chunk
     */
    private function sendChunk(Messaging $messaging, CloudMessage $cloudMessage, Collection $chunk): PushOutcome
    {
        try {
            $report = $messaging->sendMulticast($cloudMessage, array_values($chunk->map(fn (DeviceToken $token): string => $token->token)->all()));
        } catch (Throwable $e) {
            return PushFailure::outcome($chunk, $e);
        }

        return $this->outcomeOf($report, $chunk);
    }

    public function webMessage(PushMessage $message): CloudMessage
    {
        return CloudMessage::new()->withData($message->webData());
    }

    public function androidMessage(PushMessage $message): CloudMessage
    {
        $notification = ['channel_id' => self::ANDROID_CHANNEL_ID, 'sound' => 'default'];
        $config = ['priority' => 'high'];

        if ($message->collapseKey !== null && $message->collapseKey !== '') {
            // A newer push of the same kind replaces the older one, in the
            // tray (tag) and in FCM's queue for an offline device (collapse_key).
            $notification['tag'] = $message->collapseKey;
            $config['collapse_key'] = $message->collapseKey;
        }

        return CloudMessage::new()
            ->withNotification(Notification::create($message->title, $message->body))
            ->withData($message->appData())
            ->withAndroidConfig(AndroidConfig::fromArray([...$config, 'notification' => $notification]));
    }

    /**
     * @param Collection<int, DeviceToken> $chunk
     */
    private function outcomeOf(MulticastSendReport $report, Collection $chunk): PushOutcome
    {
        $idsByToken = $chunk->mapWithKeys(fn (DeviceToken $token): array => [$token->token => $token->id]);
        $dead = [];
        $retry = [];
        $rejected = [];

        foreach ($report->failures()->getItems() as $failure) {
            $target = $failure->target();
            $id = $target->type() === MessageTarget::TOKEN ? $idsByToken->get($target->value()) : null;

            if (! is_string($id)) {
                continue;
            }

            if ($failure->messageWasSentToUnknownToken() || $failure->messageTargetWasInvalid()) {
                $dead[] = $id;
            } elseif ($this->isTransient($failure->error())) {
                $retry[] = $id;
            } else {
                $rejected[] = $failure->error() === null ? 'unknown' : $failure->error()::class;
            }
        }

        if ($rejected !== []) {
            // Class names only: provider messages can carry the token.
            Log::warning('push.fcm_rejected', ['count' => count($rejected), 'errors' => array_values(array_unique($rejected))]);
        }

        return new PushOutcome($dead, $retry, sent: $chunk->count(), rejected: count($rejected));
    }

    private function isTransient(?MessagingException $error): bool
    {
        return $error instanceof QuotaExceeded
            || $error instanceof ServerError
            || $error instanceof ServerUnavailable
            || $error instanceof ApiConnectionFailed;
    }
}
