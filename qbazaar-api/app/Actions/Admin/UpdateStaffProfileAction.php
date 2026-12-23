<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Exceptions\DomainException;
use App\Models\User;
use App\Notifications\Account\StaffEmailChangedNotification;
use App\Services\Auth\LoginAttemptLimiter;
use Carbon\CarbonImmutable;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use Throwable;

/**
 * A staff member editing their own account. Changing the email or the
 * password needs the current password, so a session left open (or lifted)
 * cannot be turned into a permanent takeover. A new password also ends every
 * other session and remember-me cookie of the account.
 */
class UpdateStaffProfileAction
{
    private const string LIMITER_SCOPE = 'admin-profile-password';

    /**
     * @throws ValidationException
     */
    public function execute(User $user, string $fullName, string $email, ?string $newPassword, ?string $currentPassword): void
    {
        $oldEmail = $user->email;

        $this->apply($user, $fullName, $email, $newPassword, $currentPassword);

        if (strcasecmp($email, $oldEmail) !== 0) {
            $this->tellOldAddress($user, $oldEmail);
        }
    }

    /**
     * @throws ValidationException
     */
    private function apply(User $user, string $fullName, string $email, ?string $newPassword, ?string $currentPassword): void
    {
        $changesEmail = $email !== $user->email;
        $changesPassword = $newPassword !== null && $newPassword !== '';

        if ($changesEmail || $changesPassword) {
            $this->confirmCurrentPassword($user, $currentPassword);
        }

        $user->full_name = $fullName;
        $user->email = $email;

        if (! $changesPassword) {
            $user->save();

            return;
        }

        $user->forceFill([
            'password' => $newPassword, // hashed via $casts
            'must_change_password' => false,
            // A remember-me cookie minted before the change must not keep signing in.
            'remember_token' => Str::random(60),
        ])->save();

        // Other sessions end through AuthenticateStaffSession; this one keeps going.
        $this->sessionGuard()->logoutOtherDevices((string) $newPassword);
    }

    private function tellOldAddress(User $user, string $oldEmail): void
    {
        // The change is already saved: a queue outage must not turn it into an error page.
        try {
            Notification::route('mail', $oldEmail)
                ->notify((new StaffEmailChangedNotification(CarbonImmutable::now()))->locale($user->language->value));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * @throws ValidationException
     */
    private function confirmCurrentPassword(User $user, ?string $currentPassword): void
    {
        $limiter = new LoginAttemptLimiter(self::LIMITER_SCOPE);
        $key = (string) $user->id;

        if ($currentPassword === null || $currentPassword === '') {
            throw ValidationException::withMessages(['current_password' => __('admin.auth.current_password_required')]);
        }

        $this->ensureNotLockedOut($limiter, $key);

        if (! $user->hasPassword() || ! Hash::check($currentPassword, (string) $user->password)) {
            $limiter->recordFailure($key);

            throw ValidationException::withMessages(['current_password' => __('admin.auth.current_password_wrong')]);
        }

        $limiter->clear($key);
    }

    /**
     * @throws ValidationException
     */
    private function ensureNotLockedOut(LoginAttemptLimiter $limiter, string $key): void
    {
        try {
            $limiter->ensureNotLockedOut($key);
        } catch (DomainException) {
            throw ValidationException::withMessages([
                'current_password' => __('auth.throttle', ['seconds' => $limiter->lockedForSeconds($key)]),
            ]);
        }
    }

    private function sessionGuard(): SessionGuard
    {
        $guard = Auth::guard('web');

        if (! $guard instanceof SessionGuard) {
            throw new LogicException('Staff profile changes require the session-based web guard.');
        }

        return $guard;
    }
}
