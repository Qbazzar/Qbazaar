<?php

declare(strict_types=1);

namespace App\Services\Mailbox;

/** One cursor page of threads: ids of the first and last thread drive prev/next. */
final readonly class ThreadPage
{
    /** @param list<MailThread> $threads */
    public function __construct(
        public array $threads,
        public bool $hasMore,
    ) {}

    public function firstId(): ?string
    {
        return $this->threads[0]->id ?? null;
    }

    public function lastId(): ?string
    {
        return $this->threads === [] ? null : $this->threads[array_key_last($this->threads)]->id;
    }
}
