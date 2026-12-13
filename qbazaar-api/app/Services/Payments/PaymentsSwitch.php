<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Enums\PlatformSetting;
use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Services\Settings\SettingsService;
use Throwable;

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

    /**
     * Fails closed: when the cache or the settings table cannot be read the
     * answer is "off", the error is reported, and no money moves. It is not
     * memoised on purpose: queue workers live for days and must see a change
     * of the setting without a restart (the settings map is already one cached read).
     */
    public function enabled(): bool
    {
        try {
            return $this->settings->enabled(PlatformSetting::PAYMENTS_ENABLED);
        } catch (Throwable $e) {
            report($e);

            return false;
        }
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
