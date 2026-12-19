<?php

declare(strict_types=1);

namespace App\Enums;

use App\Models\User;
use App\Services\Payments\PaymentsSwitch;

/**
 * Tabs of the integrations section of /admin/settings. Contact data is public
 * and follows settings.manage; everything else holds credentials and is
 * limited to integrations.manage (super_admin). That includes the
 * bank account sellers are told to pay: changing it redirects their money.
 * The bank and payment gateway tabs are hidden (and their input refused)
 * while the payments switch is off.
 */
enum IntegrationGroup: string
{
    case CONTACT = 'contact';
    case EMAIL = 'email';
    case SMS = 'sms';
    case GOOGLE = 'google';
    case APPLE = 'apple';
    case FACEBOOK = 'facebook';
    case PUSH = 'push';
    case ANTIBOT = 'antibot';
    case PAYMENT = 'payment';
    case BANK = 'bank';

    public function permission(): string
    {
        return $this === self::CONTACT ? 'settings.manage' : 'integrations.manage';
    }

    /** Groups that only make sense while payments are on. */
    public function needsPayments(): bool
    {
        return $this === self::PAYMENT || $this === self::BANK;
    }

    /**
     * @return list<self>
     */
    public static function visibleTo(?User $user): array
    {
        if ($user === null) {
            return [];
        }

        $paymentsOn = app(PaymentsSwitch::class)->enabled();

        return array_values(array_filter(
            self::cases(),
            fn (self $group): bool => $user->can($group->permission()) && ($paymentsOn || ! $group->needsPayments()),
        ));
    }
}
