<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where the new-device code can go: always to a destination the account has
 * already verified, never to one it has only typed in.
 */
enum DeviceCodeChannel: string
{
    case SMS = 'sms';
    case EMAIL = 'email';
}
