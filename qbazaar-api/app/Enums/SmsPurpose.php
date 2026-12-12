<?php

declare(strict_types=1);

namespace App\Enums;

enum SmsPurpose: string
{
    case OTP = 'otp';
    case DEVICE_CHECK = 'device_check';
    case TEST = 'test';

    public static function forOtp(OtpPurpose $purpose): self
    {
        return $purpose === OtpPurpose::NEW_DEVICE ? self::DEVICE_CHECK : self::OTP;
    }
}
