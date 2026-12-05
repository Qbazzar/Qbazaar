<?php

declare(strict_types=1);

namespace App\Actions\Finance;

use App\Data\Account\StepUpProof;
use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Models\BankAccount;
use App\Models\User;
use App\Notifications\Finance\PayoutAccountAddedNotification;
use App\Services\Account\StepUpVerifier;
use App\Services\Finance\BankAccountService;

/**
 * A user saves a payout account and is told about it by email and in the
 * app, whichever device added it. A session alone is not enough: the add is
 * confirmed with the password or the emailed code (StepUpVerifier), as the
 * other sensitive account changes. The limit and duplicate checks run after
 * the proof and before the code is spent, so a refused add keeps the code.
 * The notice goes out after the account is committed, so a refused request
 * sends none.
 */
class AddBankAccountAction
{
    public function __construct(
        private readonly BankAccountService $bankAccounts,
        private readonly StepUpVerifier $stepUp,
    ) {}

    /**
     * @throws DomainException USER_004 / ACCOUNT_001 for a wrong proof, AUTH_006 while locked, BANK_002 / BANK_003 when refused
     */
    public function __invoke(User $user, StepUpProof $proof, string $holderName, string $iban, ?string $bankName, bool $makeDefault): BankAccount
    {
        $this->stepUp->verify(
            $user,
            $proof,
            ErrorCode::USER_PASSWORD_CURRENT_REQUIRED,
            fn () => $this->bankAccounts->ensureCanAdd($user, $iban),
        );

        $account = $this->bankAccounts->create($user, $holderName, $iban, $bankName, $makeDefault);

        $user->notify(new PayoutAccountAddedNotification($account->id, $account->iban_last4));

        return $account;
    }
}
