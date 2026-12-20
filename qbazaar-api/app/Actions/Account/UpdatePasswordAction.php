<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Data\Account\StepUpProof;
use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Models\User;
use App\Services\Account\StepUpVerifier;
use App\Services\Auth\RefreshTokenService;
use App\Services\Demo\DemoAccountGuard;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Changes a user's password, then forces a re-login on every device EXCEPT
 * the one performing the change.
 *
 * Why burn other sessions?
 *  - A password change is the standard "I think my account was compromised"
 *    self-remediation. Leaving every other session signed in would defeat the
 *    purpose; users expect the change to invalidate everything they didn't
 *    explicitly authorise.
 *
 * Why keep the CURRENT session alive?
 *  - Re-prompting the very user who just confirmed the change and typed a
 *    new password to log in again on the active device is a poor UX and
 *    would surprise every modern app's users.
 *
 * The change is confirmed with the current password or, for accounts that
 * never had one, with the emailed step-up code (StepUpVerifier).
 */
class UpdatePasswordAction
{
    public function __construct(
        private readonly RefreshTokenService $refreshTokens,
        private readonly StepUpVerifier $stepUp,
        private readonly DemoAccountGuard $demo,
    ) {}

    /**
     * @throws DomainException ACCOUNT_007 for a demo account, USER_004 for a wrong current password, ACCOUNT_001 for a wrong, expired or spent code
     */
    public function execute(User $user, StepUpProof $proof, string $newPassword, ?PersonalAccessToken $currentToken = null): void
    {
        $this->demo->ensureNotDemo($user);

        $this->stepUp->verify($user, $proof, ErrorCode::USER_PASSWORD_CURRENT_REQUIRED);

        // Mutate password — the 'hashed' cast on User does the hashing for us.
        // Using forceFill so this works regardless of $fillable hygiene.
        $user->forceFill(['password' => $newPassword, 'remember_token' => Str::random(60)])->save();

        // The current session's refresh token survives, or this device would
        // be signed out as soon as its access token expires.
        $this->refreshTokens->burnOtherSessions($user, $currentToken);

        // Burn every Sanctum personal access token EXCEPT the current one.
        $currentId = $currentToken?->getKey();

        $query = $user->tokens();
        if ($currentId !== null) {
            $query->whereKeyNot($currentId);
        }
        $query->delete();
    }
}
