<?php

declare(strict_types=1);

namespace App\Services\Account;

use App\Data\Account\StepUpProof;
use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Models\User;
use App\Notifications\Account\StepUpLockedNotification;
use App\Services\Auth\LoginAttemptLimiter;
use App\Services\Demo\DemoAccountGuard;
use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Checks the step-up proof before a password change, an account deletion,
 * or adding or removing a payout bank account.
 *
 * Passwordless accounts can only confirm with the emailed code, so the code
 * path goes through the same ReauthCodeService as the email and phone
 * changes: same attempt limit, same single use, same ACCOUNT_001 error.
 *
 * Wrong passwords count per account like failed sign-ins: after the same
 * number of misses the password path locks for the sign-in lockout time
 * (AUTH_006), so a session alone cannot guess its way to the password.
 * The owner is told once per lockout (StepUpLockedNotification).
 */
class StepUpVerifier
{
    private readonly LoginAttemptLimiter $passwordAttempts;

    public function __construct(
        private readonly ReauthCodeService $reauthCodes,
        private readonly DemoAccountGuard $demo,
    ) {
        $this->passwordAttempts = LoginAttemptLimiter::forStepUp();
    }

    /**
     * $thenCheck runs after the proof is verified and before the code is
     * spent, so a request it refuses keeps the user's code. Running it after
     * the proof means only the account's owner learns why it was refused.
     *
     * @param ErrorCode $wrongPassword the endpoint's existing error for a wrong password
     * @param (Closure(): void)|null $thenCheck
     *
     * @throws DomainException ACCOUNT_007 for a demo account, which never changes its security settings
     */
    public function verify(User $user, StepUpProof $proof, ErrorCode $wrongPassword, ?Closure $thenCheck = null): void
    {
        $this->demo->ensureNotDemo($user);

        if ($proof->reauthCode !== null) {
            $this->reauthCodes->consume($user, $proof->reauthCode, $thenCheck);

            return;
        }

        $this->passwordAttempts->ensureNotLockedOut($user->id);

        if (! $user->passwordMatches((string) $proof->password)) {
            if ($this->passwordAttempts->recordFailure($user->id)) {
                $this->noticeLockout($user);
            }

            throw new DomainException($wrongPassword);
        }

        $this->passwordAttempts->clear($user->id);

        if ($thenCheck !== null) {
            $thenCheck();
        }
    }

    /**
     * Racing requests can each use up the last attempt; the cache key lives
     * as long as the lockout, so only one of them sends the notice.
     */
    private function noticeLockout(User $user): void
    {
        $seconds = max(60, $this->passwordAttempts->lockedForSeconds($user->id));

        if (! Cache::add("account:step-up:lockout-notice:{$user->id}", true, $seconds)) {
            return;
        }

        $user->notify(new StepUpLockedNotification((int) ceil($seconds / 60)));
    }
}
