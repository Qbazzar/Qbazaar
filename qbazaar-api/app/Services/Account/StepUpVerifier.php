<?php

declare(strict_types=1);

namespace App\Services\Account;

use App\Data\Account\StepUpProof;
use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Models\User;
use Closure;

/**
 * Checks the step-up proof before a password change or an account deletion.
 *
 * Passwordless accounts can only confirm with the emailed code, so the code
 * path goes through the same ReauthCodeService as the email and phone
 * changes: same attempt limit, same single use, same ACCOUNT_001 error.
 */
class StepUpVerifier
{
    public function __construct(private readonly ReauthCodeService $reauthCodes) {}

    /**
     * $thenCheck runs after the proof is verified and before the code is
     * spent, so a request it refuses keeps the user's code. Running it after
     * the proof means only the account's owner learns why it was refused.
     *
     * @param ErrorCode $wrongPassword the endpoint's existing error for a wrong password
     * @param (Closure(): void)|null $thenCheck
     *
     * @throws DomainException
     */
    public function verify(User $user, StepUpProof $proof, ErrorCode $wrongPassword, ?Closure $thenCheck = null): void
    {
        if ($proof->reauthCode !== null) {
            $this->reauthCodes->consume($user, $proof->reauthCode, $thenCheck);

            return;
        }

        if (! $user->passwordMatches((string) $proof->password)) {
            throw new DomainException($wrongPassword);
        }

        if ($thenCheck !== null) {
            $thenCheck();
        }
    }
}
