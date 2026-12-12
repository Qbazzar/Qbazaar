<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Money;

enum SettingType: string
{
    case INTEGER = 'integer';
    case DECIMAL = 'decimal';
    case BOOLEAN = 'boolean';

    /**
     * Money stays an exact two-decimal string, never a float, on its way to
     * a decimal column comparison. A switch is stored as 1 or 0.
     */
    public function cast(mixed $value): int|string
    {
        return match ($this) {
            self::INTEGER => (int) $value,
            self::DECIMAL => Money::round(is_int($value) ? $value : (string) $value),
            self::BOOLEAN => filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 1 : 0,
        };
    }

    /**
     * @return list<string>
     */
    public function rules(int|float $min, int|float $max): array
    {
        if ($this === self::BOOLEAN) {
            return ['sometimes', 'boolean'];
        }

        $typeRules = match ($this) {
            self::INTEGER => ['integer'],
            self::DECIMAL => ['numeric', 'decimal:0,2'],
            self::BOOLEAN => ['boolean'],
        };

        return ['required', ...$typeRules, "min:{$min}", "max:{$max}"];
    }
}
