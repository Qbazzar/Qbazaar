<?php

declare(strict_types=1);

namespace App\Actions\Finance;

use App\Data\Account\StepUpProof;
use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Models\User;
use App\Services\Account\StepUpVerifier;
use App\Services\Finance\BankAccountService;

/**
 * Removing the default payout account hands the default to another one, so
 * a removal is confirmed like an add. The account is looked up after the
 * proof and before the code is spent: a wrong id keeps the code.
 */
class RemoveBankAccountAction
{
    public function __construct(
        private readonly BankAccountService $bankAccounts,
        private readonly StepUpVerifier $stepUp,
    ) {}

    /**
     * @throws DomainException USER_004 / ACCOUNT_001 for a wrong proof, AUTH_006 while locked, BANK_001 when not the user's
     */
    public function __invoke(User $user, string $accountId, StepUpProof $proof): void
    {
        $this->stepUp->verify(
            $user,
            $proof,
            ErrorCode::USER_PASSWORD_CURRENT_REQUIRED,
            function () use ($user, $accountId): void {
                $this->bankAccounts->findOwned($user, $accountId);
            },
        );

        $this->bankAccounts->delete($user, $accountId);
    }
}
