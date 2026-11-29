<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where a device token came from, which decides how a push reaches it:
 * web and Android tokens are FCM registration tokens, iOS tokens are raw
 * APNs device tokens that only APNs can deliver to.
 */
enum DevicePlatform: string
{
    case WEB = 'web';
    case ANDROID = 'android';
    case IOS = 'ios';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
