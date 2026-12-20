<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Spends the same time on a password check as a real account would, so the
 * answer time does not tell a known address from an unknown one.
 */
class DummyPasswordCheck
{
    private static ?string $hash = null;

    public function run(string $plain): void
    {
        self::$hash ??= Hash::make(Str::random(32));

        Hash::check($plain, self::$hash);
    }
}
