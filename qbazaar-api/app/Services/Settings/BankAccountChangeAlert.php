<?php

declare(strict_types=1);

namespace App\Services\Settings;

use App\Enums\UserStatus;
use App\Models\User;
use App\Notifications\Admin\PlatformBankAccountChangedNotification;
use App\Services\Admin\StaffDirectory;
use Illuminate\Support\Facades\Notification;

/**
 * Warns every other super admin when the IBAN or beneficiary sellers pay
 * into changes. Recipients come from one pivot lookup plus one users query.
 */
class BankAccountChangeAlert
{
    public const string PERMISSION = 'integrations.manage';

    public function __construct(
        private readonly StaffDirectory $staff,
    ) {}

    /**
     * @param array{old: ?string, new: ?string} $iban
     * @param array{old: ?string, new: ?string} $beneficiary
     */
    public function send(User $actor, array $iban, array $beneficiary): void
    {
        $ids = array_values(array_diff($this->staff->idsWithPermission(self::PERMISSION), [(string) $actor->id]));

        if ($ids === []) {
            return;
        }

        $recipients = User::query()->whereIn('id', $ids)->where('status', UserStatus::ACTIVE->value)->get();

        Notification::send($recipients, new PlatformBankAccountChangedNotification(
            $actor->full_name,
            now()->toIso8601String(),
            $iban,
            $beneficiary,
        ));
    }
}
