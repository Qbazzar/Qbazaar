<?php

declare(strict_types=1);

namespace App\Services\Sms;

use App\Enums\SmsProvider;
use App\Enums\SmsStatus;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Infobip SMS API v3 (POST /sms/3/messages). v3 is the current API, takes a
 * client messageId per destination (so our row id comes back in reports) and
 * a per-message delivery webhook, which the older /sms/2/text/advanced does
 * not offer in the same request.
 */
class InfobipSmsDriver implements SmsDriver
{
    public const string AUTH_API_KEY = 'api_key';

    public const string AUTH_BASIC = 'basic';

    private const int TIMEOUT_SECONDS = 6;

    private const int CONNECT_TIMEOUT_SECONDS = 3;

    public function __construct(private readonly InfobipWebhookSecret $webhookSecret) {}

    public function provider(): SmsProvider
    {
        return SmsProvider::INFOBIP;
    }

    public function isConfigured(): bool
    {
        return $this->baseUrl() !== ''
            && $this->sender() !== ''
            && $this->hasCredentials();
    }

    public function send(string $to, OutboundSms $sms, string $reference): SmsDriverResult
    {
        if (! $this->isConfigured()) {
            throw new SmsSendException('not_configured', 'Infobip is not fully configured.');
        }

        if (preg_match('/^\+[1-9]\d{6,14}$/', $to) !== 1) {
            throw new SmsSendException('invalid_destination', 'The number is not in international format.');
        }

        $response = $this->post('/sms/3/messages', $this->payload($to, $sms, $reference));

        return $this->parse($response, $reference);
    }

    /**
     * Unconsumed delivery reports, newest batch first (the poll fallback).
     *
     * @return list<array<string, mixed>>
     * @throws SmsSendException
     */
    public function fetchReports(int $limit = 1000): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        $response = $this->get('/sms/3/reports', ['limit' => $limit]);
        $this->guardStatus($response);

        /** @var list<array<string, mixed>> */
        return (array) ($response->json('results') ?? []);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(string $to, OutboundSms $sms, string $reference): array
    {
        $message = [
            'sender' => $this->sender(),
            'destinations' => [['to' => ltrim($to, '+'), 'messageId' => $reference]],
            'content' => ['text' => $sms->body],
        ];

        $notifyUrl = $this->webhookSecret->url();
        if ($notifyUrl !== null) {
            $message['webhooks'] = ['delivery' => ['url' => $notifyUrl, 'intermediateReport' => false], 'contentType' => 'application/json'];
        }

        return ['messages' => [$message]];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function post(string $path, array $payload): Response
    {
        try {
            return $this->request()->post($path, $payload);
        } catch (ConnectionException) {
            // The exception text can carry the URL; keep only the fact.
            throw new SmsSendException('connection_failed', 'Infobip did not answer in time.', retryable: true);
        }
    }

    /**
     * @param array<string, mixed> $query
     */
    private function get(string $path, array $query): Response
    {
        try {
            return $this->request()->get($path, $query);
        } catch (ConnectionException) {
            throw new SmsSendException('connection_failed', 'Infobip did not answer in time.', retryable: true);
        }
    }

    private function parse(Response $response, string $reference): SmsDriverResult
    {
        $this->guardStatus($response);

        $item = (array) ($response->json('messages.0') ?? []);
        $status = (array) ($item['status'] ?? []);

        if (($status['groupName'] ?? '') === 'REJECTED') {
            throw new SmsSendException(
                'rejected:' . (string) ($status['name'] ?? 'UNKNOWN'),
                $this->clean((string) ($status['description'] ?? 'Message rejected.')),
            );
        }

        return new SmsDriverResult((string) ($item['messageId'] ?? $reference), SmsStatus::SENT);
    }

    private function guardStatus(Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        [$providerCode, $text] = $this->errorDetail($response);
        $code = 'http_' . $response->status() . ($providerCode !== '' ? ':' . $providerCode : '');
        $description = $this->clean($text !== '' ? $text : 'Infobip returned an error.');
        $retryable = $response->serverError() || in_array($response->status(), [408, 429], true);

        throw new SmsSendException($code, $description, $retryable);
    }

    /**
     * v3 answers `{errorCode, description, violations[]}`; the older APIs
     * answer `{requestError: {serviceException: {messageId, text}}}`.
     *
     * @return array{string, string} provider code and human text
     */
    private function errorDetail(Response $response): array
    {
        $errorCode = $response->json('errorCode');
        if (is_string($errorCode) && $errorCode !== '') {
            $violations = array_map(
                fn (mixed $v): string => is_array($v) ? trim((string) ($v['property'] ?? '') . ' ' . (string) ($v['violation'] ?? '')) : '',
                (array) ($response->json('violations') ?? []),
            );
            $text = trim((string) $response->json('description') . ' ' . implode('; ', array_filter($violations)));

            return [mb_substr($this->clean($errorCode), 0, 60), $text];
        }

        $legacy = (array) ($response->json('requestError.serviceException') ?? []);

        return [mb_substr($this->clean((string) ($legacy['messageId'] ?? '')), 0, 60), (string) ($legacy['text'] ?? '')];
    }

    /** Provider text can echo a number; never keep one. */
    private function clean(string $text): string
    {
        return mb_substr((string) preg_replace('/\+?\d{7,}/', '[number]', $text), 0, 255);
    }

    private function request(): PendingRequest
    {
        $request = Http::baseUrl($this->baseUrl())
            ->acceptJson()
            ->asJson()
            ->timeout(self::TIMEOUT_SECONDS)
            ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS);

        if ($this->authMode() === self::AUTH_BASIC) {
            return $request->withBasicAuth($this->setting('username'), $this->setting('password'));
        }

        return $request->withHeaders(['Authorization' => 'App ' . $this->setting('api_key')]);
    }

    private function hasCredentials(): bool
    {
        return $this->authMode() === self::AUTH_BASIC
            ? $this->setting('username') !== '' && $this->setting('password') !== ''
            : $this->setting('api_key') !== '';
    }

    private function authMode(): string
    {
        return $this->setting('auth_mode') === self::AUTH_BASIC ? self::AUTH_BASIC : self::AUTH_API_KEY;
    }

    private function baseUrl(): string
    {
        $url = rtrim($this->setting('base_url'), '/');

        return preg_match('#^https://[a-z0-9.-]+(:\d+)?$#i', $url) === 1 ? $url : '';
    }

    private function sender(): string
    {
        // A numeric sender is sent without its "+", as Infobip expects.
        return ltrim($this->setting('sender'), '+');
    }

    private function setting(string $name): string
    {
        return trim((string) config("services.infobip.{$name}", ''));
    }
}
