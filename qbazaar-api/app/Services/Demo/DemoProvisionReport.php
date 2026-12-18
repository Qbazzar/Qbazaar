<?php

declare(strict_types=1);

namespace App\Services\Demo;

/**
 * What a provisioning run did. Counts only, never a password.
 */
final readonly class DemoProvisionReport
{
    /**
     * @param list<string> $identifiers the sign-in email of each account
     */
    public function __construct(
        public int $created,
        public int $updated,
        public int $passwordsSet,
        public array $identifiers,
    ) {}
}
