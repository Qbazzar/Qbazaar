<?php

declare(strict_types=1);

namespace App\Data\Account;

use Spatie\LaravelData\Data;

/**
 * Privacy preferences a user can toggle on their account.
 *
 * Stored as a JSON column on `users.privacy_settings`. The User model casts the
 * column to this DTO, so business code reads typed booleans instead of an array
 * with missing keys. Phone and email are private by default; a seller
 * has to opt in before either is served to other people.
 */
class PrivacySettings extends Data
{
    public function __construct(
        public bool $show_phone = false,
        public bool $show_email = false,
        public bool $allow_chat = true,
        public bool $indexed_by_search = true,
    ) {}

    /**
     * Convenience factory used by the User model cast when the DB value is null
     * (legacy rows that pre-date the `privacy_settings` migration default).
     */
    public static function defaults(): self
    {
        return new self;
    }
}
