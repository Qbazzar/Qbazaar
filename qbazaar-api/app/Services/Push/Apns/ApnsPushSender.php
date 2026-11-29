<?php

declare(strict_types=1);

namespace App\Services\Push\Apns;

use App\Models\DeviceToken;
use App\Services\Push\PushConfiguration;
use App\Services\Push\PushFailure;
use App\Services\Push\PushMessage;
use App\Services\Push\PushOutcome;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * iOS pushes straight to APNs over HTTP/2 with token-based auth: FCM cannot
 * deliver to the raw APNs device tokens the app registers.
 *
 * One pool per call shares a single curl multi handle, so every device of
 * the user goes over the same multiplexed HTTP/2 connection.
 */
class ApnsPushSender
{
    /** What an APNs device token looks like; registration enforces the same rule. */
    public const string TOKEN_PATTERN = '/^[0-9a-fA-F]{64,200}$/';

    private const string PRODUCTION_HOST = 'https://api.push.apple.com';

    private const string SANDBOX_HOST = 'https://api.sandbox.push.apple.com';

    /** The device token will never work again. */
    private const array DEAD_REASONS = ['BadDeviceToken', 'Unregistered', 'ExpiredToken'];

    /** The provider token was refused: sign a fresh one and try again. */
    private const array PROVIDER_TOKEN_REASONS = ['ExpiredProviderToken', 'InvalidProviderToken'];

    private const int TIMEOUT_SECONDS = 10;

    private const int CONNECT_TIMEOUT_SECONDS = 5;

    public function __construct(
        private readonly PushConfiguration $configuration,
        private readonly ApnsTokenProvider $providerToken,
    ) {}

    /**
     * @param Collection<int, DeviceToken> $tokens ios tokens
     */
    public function send(Collection $tokens, PushMessage $message): PushOutcome
    {
        // Rows saved before registration enforced hex are never put in a URL: dead, pruned, no retry.
        $isHex = fn (DeviceToken $token): bool => preg_match(self::TOKEN_PATTERN, $token->token) === 1;
        $valid = $tokens->filter($isHex);
        $invalid = $tokens->reject($isHex);
        $outcome = new PushOutcome(deadTokenIds: array_values($invalid->map(fn (DeviceToken $token): string => $token->id)->all()), sent: $invalid->count());

        if ($valid->isEmpty()) {
            return $outcome;
        }

        try {
            return $outcome->merge($this->push($valid->values(), $message));
        } catch (Throwable $e) {
            // A bad signing key or missing credentials: nothing was sent, nothing to retry.
            return $outcome->merge(PushFailure::outcome($valid, $e));
        }
    }

    /**
     * @param Collection<int, DeviceToken> $tokens
     */
    private function push(Collection $tokens, PushMessage $message): PushOutcome
    {
        $url = $this->host() . '/3/device/';
        $headers = $this->headers($message);
        $body = (string) json_encode($this->payload($message), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $bearer = $this->providerToken->token();

        $responses = Http::pool(fn (Pool $pool): array => $tokens->map(
            fn (DeviceToken $token) => $pool->as($token->id)
                ->withOptions(['version' => 2.0])
                ->timeout(self::TIMEOUT_SECONDS)
                ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
                ->withToken($bearer)
                ->withHeaders($headers)
                ->withBody($body, 'application/json')
                ->post($url . $token->token),
        )->all());

        return $this->outcomeOf($responses);
    }

    /**
     * Custom keys sit at the top level, the same keys Android gets as data.
     * expo-notifications reads a remote push's data from the top-level
     * "body" key when it is a dictionary, so the data rides there too.
     *
     * @return array<string, mixed>
     */
    public function payload(PushMessage $message): array
    {
        $aps = [
            'alert' => ['title' => $message->title, 'body' => $message->body],
            'sound' => 'default',
        ];

        $threadId = $message->threadId();
        if ($threadId !== null) {
            $aps['thread-id'] = $threadId;
        }

        return [...$message->appData(), 'body' => $message->appData(), 'aps' => $aps];
    }

    /**
     * @return array<string, string>
     */
    private function headers(PushMessage $message): array
    {
        $headers = [
            'apns-topic' => $this->configuration->apns('topic'),
            'apns-push-type' => 'alert',
            'apns-priority' => '10',
        ];

        if ($message->collapseKey !== null) {
            $headers['apns-collapse-id'] = substr($message->collapseKey, 0, 64);
        }

        return $headers;
    }

    private function host(): string
    {
        return $this->configuration->apns('environment') === 'sandbox' ? self::SANDBOX_HOST : self::PRODUCTION_HOST;
    }

    /**
     * @param array<array-key, mixed> $responses keyed by device-token id
     */
    private function outcomeOf(array $responses): PushOutcome
    {
        $dead = [];
        $retry = [];
        $rejected = [];

        foreach ($responses as $id => $response) {
            $id = (string) $id;

            // A connection that failed or timed out comes back as an exception.
            if (! $response instanceof Response) {
                $retry[] = $id;

                continue;
            }

            if ($response->successful()) {
                continue;
            }

            $reason = $response->json('reason');
            $reason = is_string($reason) ? $reason : '';

            if ($response->status() === 410 || in_array($reason, self::DEAD_REASONS, true)) {
                $dead[] = $id;
            } elseif (in_array($reason, self::PROVIDER_TOKEN_REASONS, true)) {
                $this->providerToken->forget();
                $retry[] = $id;
            } elseif ($response->status() === 429 || $response->serverError()) {
                $retry[] = $id;
            } else {
                $rejected[] = $reason !== '' ? $reason : (string) $response->status();
            }
        }

        if ($rejected !== []) {
            // APNs reasons only (BadTopic, DeviceTokenNotForTopic, ...): never the token or the key.
            Log::warning('push.apns_rejected', ['count' => count($rejected), 'reasons' => array_values(array_unique($rejected))]);
        }

        return new PushOutcome($dead, $retry, sent: count($responses), rejected: count($rejected));
    }
}
