<?php

declare(strict_types=1);

namespace App\Services\Push;

/**
 * What a sender learnt about the devices it pushed to: which tokens are dead
 * for good (pruned), which hit a transient error (retried later) and how
 * many the provider refused for another reason (logged, not retried).
 * failureClasses names the exceptions of sends that can never succeed as
 * configured (credentials, signing key): logged once, never retried.
 */
final readonly class PushOutcome
{
    /**
     * @param list<string> $deadTokenIds
     * @param list<string> $retryTokenIds
     * @param list<class-string> $failureClasses
     */
    public function __construct(
        public array $deadTokenIds = [],
        public array $retryTokenIds = [],
        public int $sent = 0,
        public int $rejected = 0,
        public array $failureClasses = [],
    ) {}

    public function merge(self $other): self
    {
        return new self(
            [...$this->deadTokenIds, ...$other->deadTokenIds],
            [...$this->retryTokenIds, ...$other->retryTokenIds],
            $this->sent + $other->sent,
            $this->rejected + $other->rejected,
            [...$this->failureClasses, ...$other->failureClasses],
        );
    }

    public function delivered(): int
    {
        return max(0, $this->sent - count($this->deadTokenIds) - count($this->retryTokenIds) - $this->rejected);
    }
}
