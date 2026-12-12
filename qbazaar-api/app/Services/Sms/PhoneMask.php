<?php

declare(strict_types=1);

namespace App\Services\Sms;

/**
 * Recipients only ever appear masked ("+974******56") or as a keyed hash.
 */
final class PhoneMask
{
    public static function mask(string $phone): string
    {
        $length = strlen($phone);

        if ($length <= 6) {
            return str_repeat('*', $length);
        }

        return substr($phone, 0, 4) . str_repeat('*', $length - 6) . substr($phone, -2);
    }

    public static function hash(string $phone): string
    {
        return hash_hmac('sha256', $phone, (string) config('app.key'));
    }
}
