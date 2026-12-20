<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Models\User;
use App\Services\Auth\AccountFinder;
use App\Services\Auth\LoginAttemptLimiter;
use App\Services\Auth\MemberSignInThrottle;
use App\Services\Auth\RefreshTokenService;
use App\Services\Auth\TrustedDeviceService;
use App\Services\Demo\DemoAccountGuard;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Completes the password-reset flow.
 *
 *  - Verifies the token + email via Laravel's Password broker.
 *  - Sets the new password (hashed via User::$casts).
 *  - Burns ALL refresh tokens for the user (forces re-login on every device).
 *  - Burns Sanctum personal access tokens too (same reason).
 *  - Lifts the failed-sign-in lock: the emailed link proves the mailbox, so a
 *    member who locked themselves out can sign in with the new password at
 *    once. Only a valid token reaches this, a failed reset clears nothing.
 *  - Fires Auth\Events\PasswordReset so observers (Wave 3 activity log) can
 *    log it.
 *
 * Throws DomainException(VALIDATION_FAILED) with broker-supplied details on
 * a bad / expired token so the global handler returns 422 with field-level
 * info — matching the contract's ValidationError response.
 */
class ResetPasswordAction
{
    public function __construct(
        private readonly RefreshTokenService $refreshTokens,
        private readonly TrustedDeviceService $trustedDevices,
        private readonly MemberSignInThrottle $signInThrottle,
        private readonly AccountFinder $accounts,
        private readonly DemoAccountGuard $demo,
    ) {}

    /**
     * @throws DomainException
     */
    public function execute(string $email, string $token, string $password): void
    {
        $account = $this->accounts->byEmail($email);

        if ($account !== null) {
            $this->demo->ensureNotDemo($account);
        }

        // The broker only ever gets the stored address; anything else
        // answers like an unknown account.
        $status = $account === null ? Password::INVALID_USER : Password::broker()->reset(
            [
                'email' => $account->email,
                'token' => $token,
                'password' => $password,
                'password_confirmation' => $password,
            ],
            function (Authenticatable $user, string $plain): void {
                if (! $user instanceof User) {
                    return;
                }

                $user->forceFill([
                    'password' => $plain, // hashed via $casts
                    // A remember-me cookie minted before the reset must not keep signing in.
                    'remember_token' => Str::random(60),
                ])->save();

                $this->refreshTokens->burnAllForUser($user);
                $user->tokens()->delete();
                $this->trustedDevices->forgetAll($user);

                // Pushes must stop when sessions are burned — drop FCM tokens too.
                $user->deviceTokens()->delete();

                foreach (array_filter([$user->email, $user->phone]) as $identifier) {
                    $this->signInThrottle->clearForAccount($identifier);
                }

                LoginAttemptLimiter::forStepUp()->clear($user->id);

                Event::dispatch(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw new DomainException(
                ErrorCode::VALIDATION_FAILED,
                details: ['token' => [__($status)]],
            );
        }
    }
}
