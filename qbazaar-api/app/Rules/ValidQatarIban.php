<?php

declare(strict_types=1);

namespace App\Rules;

use App\Support\Iban;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A Qatari IBAN: QA, two check digits, a four-letter bank code and 21
 * alphanumerics (29 characters), with a correct ISO 13616 checksum.
 */
class ValidQatarIban implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $valid = is_string($value)
            && Iban::isValid($value)
            && preg_match('/^QA\d{2}[A-Z]{4}[A-Z0-9]{21}$/', Iban::normalize($value)) === 1;

        if (! $valid) {
            $fail('errors.validation.iban')->translate();
        }
    }
}
