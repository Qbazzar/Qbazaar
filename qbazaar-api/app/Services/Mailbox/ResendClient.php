<?php

declare(strict_types=1);

namespace App\Services\Mailbox;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The only place that talks HTTP to Resend. Retries cover connection errors
 * and 5xx only: a 4xx will not change on a second try. Reads may use the
 * quick profile (short timeout, no retry) so a page never waits on Resend.
 * A POST is never retried: whether Resend honours the idempotency key is not
 * something this client may rely on to avoid a double send.
 */
class ResendClient
{
    /**
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     *
     * @throws MailboxException
     */
    public function get(string $path, array $query = [], bool $quick = false): array
    {
        return $this->send(fn (PendingRequest $http): Response => $http->get($path, $query), quick: $quick);
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     *
     * @throws MailboxException
     */
    public function patch(string $path, array $body): array
    {
        return $this->send(fn (PendingRequest $http): Response => $http->patch($path, $body));
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, string> $headers
     * @return array<string, mixed>
     *
     * @throws MailboxException
     */
    public function post(string $path, array $body, array $headers = []): array
    {
        return $this->send(fn (PendingRequest $http): Response => $http->withHeaders($headers)->post($path, $body), retry: false);
    }

    /**
     * @param callable(PendingRequest): Response $call
     * @return array<string, mixed>
     */
    private function send(callable $call, bool $quick = false, bool $retry = true): array
    {
        $key = (string) config('services.resend.key');

        if ($key === '') {
            throw new MailboxException('The Resend API key is not set.');
        }

        try {
            $response = $call($this->request($key, $quick, $retry));
        } catch (ConnectionException|RequestException) {
            // Nothing from the original is kept: its message echoes the URL, which holds the inbox id.
            throw new MailboxUnavailableException('Resend is unreachable.');
        }

        return $this->decode($response);
    }

    private function request(string $key, bool $quick, bool $retry): PendingRequest
    {
        $http = Http::baseUrl(rtrim((string) config('services.resend.base_url'), '/'))
            ->withToken($key)
            ->acceptJson()
            ->asJson()
            ->timeout((int) config($quick ? 'qbazaar.mailbox.quick_timeout_seconds' : 'qbazaar.mailbox.timeout_seconds'));

        return $quick || ! $retry ? $http : $this->withRetry($http);
    }

    private function withRetry(PendingRequest $http): PendingRequest
    {
        return $http->retry(
            (int) config('qbazaar.mailbox.retries') + 1,
            (int) config('qbazaar.mailbox.retry_sleep_ms'),
            fn (Throwable $e): bool => $e instanceof ConnectionException
                || ($e instanceof RequestException && $e->response->serverError()),
            throw: false,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(Response $response): array
    {
        if ($response->serverError()) {
            throw new MailboxUnavailableException('Resend answered with status ' . $response->status() . '.');
        }

        if ($response->failed()) {
            throw new MailboxException('Resend answered with status ' . $response->status() . '.');
        }

        $json = $response->json();

        return is_array($json) ? $json : [];
    }
}
