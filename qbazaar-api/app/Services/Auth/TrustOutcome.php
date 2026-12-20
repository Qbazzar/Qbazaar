<?php

declare(strict_types=1);

namespace App\Services\Auth;

/**
 * Result of recording a trusted device: its row id, null when none was written (so the session can point
 * at it) and whether it counts as new to the account's owner.
 */
final readonly class TrustOutcome
{
    public function __construct(
        public ?string $deviceId,
        public bool $isNew,
    ) {}
}
