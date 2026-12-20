<?php

declare(strict_types=1);

namespace App\Services\Mailbox;

/**
 * Svix webhook signatures, which Resend uses: HMAC-SHA256 over
 * "{id}.{timestamp}.{raw body}" keyed with the base64 part of the "whsec_"
 * secret. The timestamp window is what makes a captured request useless later.
 */
class SvixSignatureVerifier
{
    public function verify(string $secret, string $id, string $timestamp, string $signatures, string $payload, int $now, int $tolerance): bool
    {
        if ($id === '' || ! ctype_digit($timestamp) || abs($now - (int) $timestamp) > $tolerance) {
            return false;
        }

        $key = base64_decode(str_starts_with($secret, 'whsec_') ? substr($secret, 6) : $secret, true);

        if ($key === false || $key === '') {
            return false;
        }

        $expected = base64_encode(hash_hmac('sha256', "{$id}.{$timestamp}.{$payload}", $key, true));

        foreach (explode(' ', $signatures) as $candidate) {
            [$version, $signature] = array_pad(explode(',', $candidate, 2), 2, '');

            if ($version === 'v1' && hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }
}
