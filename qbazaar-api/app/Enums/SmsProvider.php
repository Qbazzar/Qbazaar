<?php

declare(strict_types=1);

namespace App\Enums;

enum SmsProvider: string
{
    case LOG = 'log';
    case TWILIO = 'twilio';
    case INFOBIP = 'infobip';
}
