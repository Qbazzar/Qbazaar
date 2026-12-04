<?php

declare(strict_types=1);

namespace App\Actions\Finance;

use App\Models\BankAccount;
use App\Models\User;
use App\Notifications\Finance\PayoutAccountAddedNotification;
use App\Services\Finance\BankAccountService;

/**
 * A user saves a payout account and is told about it by email and in the
 * app, whichever device added it. The notice goes out after the account is
 * committed, so a refused request (duplicate IBAN, limit reached) sends none.
 */
class AddBankAccountAction
{
    public function __construct(private readonly BankAccountService $bankAccounts) {}

    public function __invoke(User $user, string $holderName, string $iban, ?string $bankName, bool $makeDefault): BankAccount
    {
        $account = $this->bankAccounts->create($user, $holderName, $iban, $bankName, $makeDefault);

        $user->notify(new PayoutAccountAddedNotification($account->id, $account->iban_last4));

        return $account;
    }
}
