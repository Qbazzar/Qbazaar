<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The one spelling of a typed email or phone that lookups, limiter keys and
 * one-time-code recipients all agree on. It matches how accounts are stored
 * (trimmed, ASCII lower case) and deliberately folds nothing else, so a name
 * that only looks alike stays a different name.
 */
final class IdentifierNormalizer
{
    public static function normalize(string $identifier): string
    {
        return strtolower(trim($identifier));
    }
}
