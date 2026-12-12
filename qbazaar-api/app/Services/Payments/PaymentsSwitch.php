<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Enums\PlatformSetting;
use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Services\Settings\SettingsService;

/**
 * The one answer to "are payments on?". A super admin's stored setting wins,
 * otherwise PAYMENTS_ENABLED applies. Everything that moves, charges or
 * advertises money asks here instead of reading the setting itself.
 */
class PaymentsSwitch
{
    public function __construct(
        private readonly SettingsService $settings,
    ) {}

    public function enabled(): bool
    {
        return $this->settings->enabled(PlatformSetting::PAYMENTS_ENABLED);
    }

    /**
     * @throws DomainException PAYMENTS_DISABLED while the switch is off
     */
    public function assertEnabled(): void
    {
        if (! $this->enabled()) {
            throw new DomainException(ErrorCode::PAYMENTS_DISABLED);
        }
    }
}
