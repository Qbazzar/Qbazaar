<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Enums\DeviceCodeChannel;

final readonly class PendingDeviceChallenge
{
    public function __construct(
        public string $userId,
        public DeviceContext $device,
        public DeviceCodeChannel $channel,
    ) {}
}
