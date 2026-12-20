<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Hash;

/**
 * Spends the same time on a password check as a real account would, so the
 * answer time does not tell a known address from an unknown one.
 *
 * One bcrypt check against a fixed hash at the production cost (12): nothing
 * is hashed per request, which would double the work. The hash is of a
 * throwaway random string and protects nothing.
 */
class DummyPasswordCheck
{
    private const string HASH = '$2y$12$I/UaJuTY47Zkg8bJTIHKs.z13azLj0t9KzU2dDdww.QVJc9wVdzcu';

    public function run(string $plain): void
    {
        Hash::check($plain, self::HASH);
    }
}
