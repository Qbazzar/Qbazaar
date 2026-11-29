<?php

declare(strict_types=1);

namespace App\Services\Push;

/**
 * One push, platform-neutral: the senders shape it for web, Android and iOS.
 *
 * Built from the same toArray() payload the inbox stores, so a push and the
 * bell feed never disagree. Every data value is a string because FCM rejects
 * anything else.
 */
final readonly class PushMessage
{
    /**
     * @param array<non-empty-string, string> $references ids the app routes on (conversation_id, order_id, ad_id, ...)
     */
    public function __construct(
        public string $title,
        public string $body,
        public string $category,
        public string $ctaUrl,
        public array $references = [],
        public ?string $collapseKey = null,
    ) {}

    /**
     * @param array<string, mixed> $payload a notification's toArray()
     */
    public static function fromPayload(array $payload, ?string $collapseKey = null): self
    {
        $title = is_string($payload['title'] ?? null) && $payload['title'] !== ''
            ? $payload['title']
            : (string) config('app.name');

        return new self(
            title: $title,
            body: is_string($payload['body'] ?? null) ? $payload['body'] : '',
            category: self::stringOf($payload['category'] ?? null),
            ctaUrl: self::stringOf($payload['cta_url'] ?? null),
            references: self::referencesOf($payload),
            collapseKey: $collapseKey,
        );
    }

    /**
     * The data block the web service worker reads. Kept to these four keys:
     * the web push must stay exactly as it was before native push existed.
     *
     * @return array<non-empty-string, string>
     */
    public function webData(): array
    {
        return [
            'title' => $this->title,
            'body' => $this->body,
            'category' => $this->category,
            'cta_url' => $this->ctaUrl,
        ];
    }

    /**
     * The data block the mobile app routes a tap on: explicit ids win over
     * cta_url there, so every id the notification carries goes along.
     *
     * @return array<non-empty-string, string>
     */
    public function appData(): array
    {
        return [...$this->webData(), ...$this->references];
    }

    /** Groups an iOS conversation's pushes together. */
    public function threadId(): ?string
    {
        return $this->references['conversation_id'] ?? null;
    }

    private static function stringOf(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<non-empty-string, string>
     */
    private static function referencesOf(array $payload): array
    {
        $references = [];

        foreach ($payload as $key => $value) {
            if (is_string($key) && $key !== '' && str_ends_with($key, '_id') && (is_string($value) || is_int($value)) && $value !== '') {
                $references[$key] = (string) $value;
            }
        }

        return $references;
    }
}
