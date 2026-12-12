<?php

declare(strict_types=1);

namespace App\Data\Settings;

/**
 * Where sellers send a bank transfer to the platform.
 */
final readonly class PlatformBankAccount
{
    public function __construct(
        public string $bankName,
        public string $beneficiaryName,
        public string $iban,
        public ?string $swift,
        public ?string $noteAr,
        public ?string $noteEn,
    ) {}

    /**
     * @return array{bank_name: string, beneficiary_name: string, iban: string, swift: ?string, note: array{ar: ?string, en: ?string}}
     */
    public function toArray(): array
    {
        return [
            'bank_name' => $this->bankName,
            'beneficiary_name' => $this->beneficiaryName,
            'iban' => $this->iban,
            'swift' => $this->swift,
            'note' => ['ar' => $this->noteAr, 'en' => $this->noteEn],
        ];
    }
}
