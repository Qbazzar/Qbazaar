<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Enums\DeviceCodeChannel;

/**
 * What a client needs to finish a sign-in from a new device: the opaque
 * token to send back with the code, the channel the code went by, and every
 * channel it could go by instead. Destinations are always masked.
 */
final readonly class DeviceChallenge
{
    /**
     * @param array<string, string> $destinations masked destination per available channel value
     */
    public function __construct(
        public string $token,
        public DeviceCodeChannel $channel,
        public string $maskedDestination,
        public array $destinations,
        public int $expiresIn,
        public int $canResendIn,
    ) {}
}
