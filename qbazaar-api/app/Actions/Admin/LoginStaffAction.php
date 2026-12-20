<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\StaffLoginOutcome;
use App\Models\User;
use App\Services\Admin\AdminAuditLogger;
use App\Services\Admin\TwoFactor\PendingTwoFactorLogin;
use App\Services\Admin\TwoFactor\StaffTwoFactorService;
use App\Services\Admin\TwoFactor\TrustedBrowser;
use App\Services\Auth\AccountFinder;
use App\Services\Auth\StaffSignInThrottle;
use App\Support\DummyPasswordCheck;
use App\Support\IdentifierNormalizer;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Checks a staff member's password for the admin panel's session guard.
 * Non-staff and inactive accounts get the same generic error as a wrong
 * password so the form cannot be used to probe which emails belong to staff.
 *
 * Staff with two-factor sign-in are not signed in here: the session only
 * remembers who is waiting for their code, unless this browser is trusted.
 */
class LoginStaffAction
{
    public function __construct(
        private readonly StaffTwoFactorService $twoFactor,
        private readonly TrustedBrowser $trustedBrowser,
        private readonly PendingTwoFactorLogin $pending,
        private readonly AccountFinder $accounts,
        private readonly StaffSignInThrottle $throttle,
        private readonly DummyPasswordCheck $dummyCheck,
        private readonly AdminAuditLogger $audit,
    ) {}

    /**
     * @throws ValidationException
     */
    public function execute(Request $request, string $email, string $password, bool $remember): StaffLoginOutcome
    {
        $ip = (string) $request->ip();

        $this->ensureNotLockedOut($request, $email, $ip);

        $guard = Auth::guard('web');
        if (! $guard instanceof SessionGuard) {
            throw new LogicException('Staff login requires the session-based web guard.');
        }

        $credentials = ['email' => IdentifierNormalizer::normalize($email), 'password' => $password];
        $user = $this->verifiedStaff($guard, $credentials);

        if ($user === null) {
            $this->recordFailure($email, $ip);

            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        $this->throttle->clear($email, $ip);
        $guard->getProvider()->rehashPasswordIfRequired($user, $credentials);
        $request->session()->regenerate();

        $credential = $this->twoFactor->credentialFor($user);
        if ($credential !== null && $credential->isConfirmed() && ! $this->trustedBrowser->recognises($request, $user, $credential)) {
            $this->pending->start($request, $user, $remember);

            return StaffLoginOutcome::TWO_FACTOR_REQUIRED;
        }

        $guard->login($user, $remember);
        $this->audit->recordSignIn('admin.login.succeeded', $user, $ip);

        return StaffLoginOutcome::AUTHENTICATED;
    }

    /**
     * Wrong password, unknown email, non-staff and inactive accounts all come
     * back as null; an unknown email still pays for a password check.
     *
     * @param array{email: string, password: string} $credentials
     */
    private function verifiedStaff(SessionGuard $guard, array $credentials): ?User
    {
        $user = $this->accounts->byEmail($credentials['email']);

        if ($user === null || ! $user->hasPassword()) {
            $this->dummyCheck->run($credentials['password']);

            return null;
        }

        if (! $guard->getProvider()->validateCredentials($user, $credentials)) {
            return null;
        }

        return $user->isStaff() && $user->status->canLogin() ? $user : null;
    }

    private function recordFailure(string $email, string $ip): void
    {
        $this->audit->recordSignIn('admin.login.failed', null, $ip, $email);

        // Each lockout is logged once, by the miss that closes the door, not
        // by every refused try (those never reach this method).
        foreach ($this->throttle->recordFailure($email, $ip) as $limit) {
            $this->audit->recordSignIn('admin.login.locked_out', null, $ip, $email, ['limit' => $limit]);
        }
    }

    private function ensureNotLockedOut(Request $request, string $email, string $ip): void
    {
        $seconds = $this->throttle->lockedForSeconds($email, $ip);

        if ($seconds === null) {
            return;
        }

        event(new Lockout($request));

        throw ValidationException::withMessages(['email' => __('auth.throttle', ['seconds' => $seconds])]);
    }
}
