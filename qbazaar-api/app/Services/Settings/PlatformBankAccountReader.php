<?php

declare(strict_types=1);

namespace App\Services\Settings;

use App\Data\Settings\PlatformBankAccount;
use App\Enums\IntegrationSetting;
use App\Services\Payments\PaymentsSwitch;

/**
 * The platform's receiving bank account from the integration settings. Reads
 * go through the cached settings rows, so no query runs per request. Null
 * until the bank, the beneficiary and the IBAN are all set, so sellers are
 * never shown half an account.
 */
class PlatformBankAccountReader
{
    public function __construct(
        private readonly IntegrationSettings $settings,
        private readonly PaymentsSwitch $payments,
    ) {}

    /**
     * Null as well while payments are off: nothing about the account is shown.
     */
    public function get(): ?PlatformBankAccount
    {
        if (! $this->payments->enabled()) {
            return null;
        }

        $bank = $this->settings->get(IntegrationSetting::BANK_NAME);
        $beneficiary = $this->settings->get(IntegrationSetting::BANK_BENEFICIARY);
        $iban = $this->settings->get(IntegrationSetting::BANK_IBAN);

        if ($bank === null || $beneficiary === null || $iban === null) {
            return null;
        }

        return new PlatformBankAccount(
            $bank,
            $beneficiary,
            $iban,
            $this->settings->get(IntegrationSetting::BANK_SWIFT),
            $this->settings->get(IntegrationSetting::BANK_NOTE_AR),
            $this->settings->get(IntegrationSetting::BANK_NOTE_EN),
        );
    }
}
