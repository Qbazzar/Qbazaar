<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Accepts only icon names the web can draw. "shield-alert" and "ShieldAlert" are the same
 * name, as on the web. A row saved before this check keeps its stored value, so staff can
 * still edit its other fields.
 */
class KnownIconName implements ValidationRule
{
    public function __construct(private readonly ?string $current = null) {}

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        /** @var list<string> */
        return config('icons.names', []);
    }

    public static function isKnown(string $name): bool
    {
        return in_array(self::pascalCase($name), self::names(), true);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || $value === $this->current || self::isKnown($value)) {
            return;
        }

        $fail('errors.validation.unknown_icon')->translate();
    }

    private static function pascalCase(string $name): string
    {
        return (string) preg_replace_callback(
            '/(^|-)([a-z0-9])/',
            static fn (array $match): string => strtoupper($match[2]),
            $name,
        );
    }
}
