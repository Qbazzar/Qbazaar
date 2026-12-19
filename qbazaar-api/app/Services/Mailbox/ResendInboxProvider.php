<?php

declare(strict_types=1);

namespace App\Services\Mailbox;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * Resend Inboxes (private beta): /inboxes/{inbox}/threads... for threads and
 * replies. Attachments are not documented for inbox emails, so the download
 * link comes from the Receiving API (/emails/receiving/{email}/attachments/{id}),
 * which is where inbound mail is stored.
 */
class ResendInboxProvider implements InboxProvider
{
    public function __construct(
        private readonly ResendClient $client,
        private readonly MailboxSettings $settings,
    ) {}

    public function threads(string $folder, ?bool $read, int $limit, ?string $after, ?string $before, bool $quick = false): ThreadPage
    {
        $query = array_filter([
            'folders' => $folder,
            'limit' => $limit,
            'after' => $after,
            'before' => $before,
        ], static fn (mixed $v): bool => $v !== null);

        if ($read !== null) {
            $query['read'] = $read ? 'true' : 'false';
        }

        $body = $this->client->get($this->base() . '/threads', $query, $quick);

        return new ThreadPage(
            array_map($this->thread(...), $this->rows($body)),
            (bool) ($body['has_more'] ?? false),
        );
    }

    public function messages(string $threadId): array
    {
        $body = $this->client->get($this->base() . '/threads/' . rawurlencode($threadId) . '/emails', ['limit' => 100]);

        return array_map($this->message(...), $this->rows($body));
    }

    public function markRead(string $threadId): void
    {
        $this->client->patch($this->base() . '/threads/' . rawurlencode($threadId), ['read' => true]);
    }

    public function reply(string $threadId, string $messageId, string $text, string $idempotencyKey): void
    {
        $path = $this->base() . '/threads/' . rawurlencode($threadId) . '/emails/' . rawurlencode($messageId) . '/reply';

        $this->client->post($path, ['text' => $text], ['Idempotency-Key' => $idempotencyKey]);
    }

    public function attachmentUrl(string $messageId, string $attachmentId): string
    {
        $body = $this->client->get('/emails/receiving/' . rawurlencode($messageId) . '/attachments/' . rawurlencode($attachmentId));
        $url = $body['download_url'] ?? null;

        if (! is_string($url) || ! str_starts_with($url, 'https://')) {
            throw new MailboxException('Resend returned no download link.');
        }

        return $url;
    }

    private function base(): string
    {
        return '/inboxes/' . rawurlencode($this->settings->inboxId());
    }

    /**
     * @param array<string, mixed> $body
     * @return list<array<string, mixed>>
     */
    private function rows(array $body): array
    {
        $rows = $body['data'] ?? [];

        return is_array($rows) ? array_values(array_filter($rows, 'is_array')) : [];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function thread(array $row): MailThread
    {
        return new MailThread(
            id: (string) ($row['id'] ?? ''),
            subject: (string) ($row['subject'] ?? ''),
            from: (string) ($row['from'] ?? ''),
            emailCount: (int) ($row['email_count'] ?? 1),
            read: (bool) ($row['read'] ?? true),
            hasAttachment: (bool) ($row['has_attachment'] ?? false),
            folder: (string) ($row['folder'] ?? 'inbox'),
            receivedAt: $this->date($row['received_at'] ?? null),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function message(array $row): MailMessage
    {
        $attachments = array_map(
            static fn (array $a): MailAttachment => new MailAttachment(
                (string) ($a['id'] ?? ''),
                (string) ($a['filename'] ?? 'attachment'),
                isset($a['size']) ? (int) $a['size'] : null,
            ),
            array_values(array_filter((array) ($row['attachments'] ?? []), 'is_array')),
        );

        return new MailMessage(
            id: (string) ($row['id'] ?? ''),
            inbound: ($row['direction'] ?? 'inbound') !== 'outbound',
            from: (string) ($row['from'] ?? ''),
            to: array_values(array_map('strval', (array) ($row['to'] ?? []))),
            subject: (string) ($row['subject'] ?? ''),
            html: isset($row['html']) ? (string) $row['html'] : null,
            text: isset($row['text']) ? (string) $row['text'] : null,
            attachments: $attachments,
            read: (bool) ($row['read'] ?? true),
            receivedAt: $this->date($row['received_at'] ?? null),
        );
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        try {
            return is_string($value) ? CarbonImmutable::parse($value) : null;
        } catch (Throwable) {
            return null;
        }
    }
}
