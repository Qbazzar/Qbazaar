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

    /** The character that escapes a wildcard in the patterns below. */
    public const string ESCAPE = '\\';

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

    /**
     * A phone number as it is stored (+974...) starts after the country code
     * or "+", so a leading "00" or a local "0" is dropped before the prefix match.
     */
    public function phoneDigits(): string
    {
        $digits = $this->digits();
        $local = str_starts_with($digits, '00') ? substr($digits, 2) : ltrim($digits, '0');

        return $local === '' ? $digits : $local;
    }

    /**
     * The LIKE test for one wrapped column. The escape character is bound, so
     * SQLite (tests) and MariaDB (production) read the same pattern the same way.
     */
    public static function likeSql(string $wrappedColumn): string
    {
        return $wrappedColumn . ' like ? escape ?';
    }

    private static function escape(string $value): string
    {
        return addcslashes($value, '\\%_');
    }
}
