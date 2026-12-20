<?php

declare(strict_types=1);

namespace App\Support\Admin;

/**
 * Turns what staff typed in an admin list search into safe LIKE patterns.
 *
 * Wildcards typed by staff are matched literally, and a term shorter than the
 * configured minimum is ignored so a one-letter search cannot scan a whole table.
 */
final class SearchTerm
{
    /** A phone number as staff type it: digits, an optional leading "+", spaces. */
    private const string NUMBER_PATTERN = '/^\+?\d[\d ]*$/';

    private function __construct(public readonly string $value) {}

    public static function from(?string $raw): ?self
    {
        $term = trim((string) $raw);

        if ($term === '' || mb_strlen($term) < (int) config('qbazaar.business.admin_search_min_length')) {
            return null;
        }

        return new self($term);
    }

    public function contains(): string
    {
        return '%' . self::escape($this->value) . '%';
    }

    /** Reads one range of an index, so use it for emails, phones and codes. */
    public function prefix(): string
    {
        return self::escape($this->value) . '%';
    }

    public function isEmail(): bool
    {
        return str_contains($this->value, '@');
    }

    public function isPhone(): bool
    {
        return preg_match(self::NUMBER_PATTERN, $this->value) === 1;
    }

    /** Digits only, without the "+" and spaces. */
    public function digits(): string
    {
        return str_replace(' ', '', ltrim($this->value, '+'));
    }

    private static function escape(string $value): string
    {
        return addcslashes($value, '\\%_');
    }
}
