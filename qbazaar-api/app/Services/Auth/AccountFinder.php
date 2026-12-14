<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\User;
use App\Support\IdentifierNormalizer;

/**
 * Resolves an account from a typed email or phone on the signed-out paths.
 * The database compares text by its collation, which treats some different
 * strings as equal, so the indexed query only narrows the row and the stored
 * value must still equal the typed one after the same normalisation (so a
 * stored mixed-case address keeps working).
 */
class AccountFinder
{
    public function byEmail(string $email): ?User
    {
        return $this->exact('email', IdentifierNormalizer::normalize($email));
    }

    public function byPhone(string $phone): ?User
    {
        return $this->exact('phone', IdentifierNormalizer::normalize($phone));
    }

    /**
     * A leading plus means a phone number, anything else is an email.
     */
    public function byIdentifier(string $identifier): ?User
    {
        $identifier = IdentifierNormalizer::normalize($identifier);

        return $this->exact(str_starts_with($identifier, '+') ? 'phone' : 'email', $identifier);
    }

    private function exact(string $column, string $value): ?User
    {
        /** @var User|null $user */
        $user = User::query()->where($column, $value)->first();

        if ($user === null || IdentifierNormalizer::normalize((string) $user->getAttribute($column)) !== $value) {
            return null;
        }

        return $user;
    }
}
