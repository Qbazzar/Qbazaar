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
 * and 5xx only: a 4xx will not change on a second try. A repeated POST is safe because
 * replies carry an idempotency key.
 */
class ResendClient
{
    /**
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     *
     * @throws MailboxException
     */
    public function get(string $path, array $query = []): array
    {
        return $this->send(fn (PendingRequest $http): Response => $http->get($path, $query));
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
        return $this->send(fn (PendingRequest $http): Response => $http->withHeaders($headers)->post($path, $body));
    }

    /**
     * @param callable(PendingRequest): Response $call
     * @return array<string, mixed>
     */
    private function send(callable $call): array
    {
        $key = (string) config('services.resend.key');

        if ($key === '') {
            throw new MailboxException('The Resend API key is not set.');
        }

        try {
            $response = $call($this->request($key));
        } catch (ConnectionException|RequestException $e) {
            // Only the class is kept: a message could echo request details.
            throw new MailboxException('Resend is unreachable.', 0, $e);
        }

        return $this->decode($response);
    }

    private function request(string $key): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.resend.base_url'), '/'))
            ->withToken($key)
            ->acceptJson()
            ->asJson()
            ->timeout((int) config('qbazaar.mailbox.timeout_seconds'))
            ->retry(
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
        if ($response->failed()) {
            throw new MailboxException('Resend answered with status ' . $response->status() . '.');
        }

        $json = $response->json();

        return is_array($json) ? $json : [];
    }
}
