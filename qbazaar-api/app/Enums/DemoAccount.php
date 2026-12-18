<?php

declare(strict_types=1);

namespace App\Enums;

use Database\Seeders\Demo\DemoOptions;

/**
 * The shared accounts a client signs in with to try the site, one per role.
 * The key is what the web sign-in box uses to label a row.
 */
enum DemoAccount: string
{
    case BUYER_1 = 'buyer_1';
    case BUYER_2 = 'buyer_2';
    case SELLER_INDIVIDUAL = 'seller_individual';
    case SELLER_BUSINESS = 'seller_business';
    case MODERATOR = 'moderator';
    case SUPPORT = 'support';

    public function email(): string
    {
        return 'try-' . str_replace('_', '-', $this->value) . '@' . DemoOptions::EMAIL_DOMAIN;
    }

    /** A number that cannot belong to a person: Qatari numbers never start with 0. */
    public function phone(): string
    {
        $position = array_search($this, self::cases(), true);

        return '+974000001' . sprintf('%02d', (int) $position + 1);
    }

    public function fullName(): string
    {
        return match ($this) {
            self::BUYER_1 => 'Demo Buyer 1',
            self::BUYER_2 => 'Demo Buyer 2',
            self::SELLER_INDIVIDUAL => 'Demo Seller',
            self::SELLER_BUSINESS => 'Demo Company',
            self::MODERATOR => 'Demo Moderator',
            self::SUPPORT => 'Demo Support',
        };
    }

    public function accountType(): AccountType
    {
        return $this === self::SELLER_BUSINESS ? AccountType::BUSINESS : AccountType::PRIVATE_INDIVIDUAL;
    }

    public function staffRole(): ?StaffRole
    {
        return match ($this) {
            self::MODERATOR => StaffRole::MODERATOR,
            self::SUPPORT => StaffRole::SUPPORT,
            default => null,
        };
    }

    public function isStaff(): bool
    {
        return $this->staffRole() !== null;
    }

    /**
     * Company details of the business seller, in the shape the profile action takes.
     *
     * @return array<string, mixed>
     */
    public function businessProfile(): array
    {
        return [
            'business_name' => 'Demo Electronics',
            'about' => 'A sample company account for trying QBazaar: phones, laptops and accessories.',
            'legal_name' => 'Demo Electronics Trading W.L.L.',
            'commercial_registration_number' => 'DEMO-000001',
            'contact_phone' => $this->phone(),
            'contact_email' => $this->email(),
            'address' => 'Doha, Qatar',
            'opening_hours' => array_map(
                static fn (string $day): array => ['day' => $day, 'closed' => $day === 'fri', 'open' => $day === 'fri' ? null : '09:00', 'close' => $day === 'fri' ? null : '21:00'],
                ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'],
            ),
        ];
    }
}
