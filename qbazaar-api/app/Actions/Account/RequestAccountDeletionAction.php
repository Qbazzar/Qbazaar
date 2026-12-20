<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Data\Account\StepUpProof;
use App\Enums\UserStatus;
use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Jobs\DeleteAccountJob;
use App\Models\User;
use App\Services\Account\AccountDeletionGuard;
use App\Services\Account\StepUpVerifier;
use App\Services\Auth\RefreshTokenService;
use App\Services\Auth\TrustedDeviceService;
use App\Services\Demo\DemoAccountGuard;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Schedules a user's account for hard deletion after a grace period
 * (`qbazaar.account.deletion_grace_period_days`, default 30).
 *
 * State transitions:
 *   ACTIVE → PENDING_DELETION
 *   sessions: all burnt (refresh + PAT) so the user is signed out everywhere.
 *
 * Confirmed with the password or the emailed code (StepUpVerifier), then
 * refused while the user owes commission, has an order in progress or money
 * in the wallet (AccountDeletionGuard); the job checks both again before
 * erasing. The guard runs after the proof, so a debt or an order is only
 * revealed to the account's owner, and before the code is spent, so a
 * refused deletion leaves the code usable once the blocker is cleared.
 *
 * The cancel path is implicit — if the user signs back in during the grace
 * window the LoginController flips them back to ACTIVE and the queued
 * DeleteAccountJob re-checks the status before doing anything destructive.
 */
class RequestAccountDeletionAction
{
    public function __construct(
        private readonly RefreshTokenService $refreshTokens,
        private readonly TrustedDeviceService $trustedDevices,
        private readonly AccountDeletionGuard $guard,
        private readonly StepUpVerifier $stepUp,
        private readonly DemoAccountGuard $demo,
    ) {}

    /**
     * @throws DomainException USER_005 / ACCOUNT_001 for a wrong proof, ACCOUNT_003-006 when the guard refuses
     */
    public function execute(User $user, StepUpProof $proof, ?string $reason = null): CarbonImmutable
    {
        $this->demo->ensureNotDemo($user);

        $this->stepUp->verify(
            $user,
            $proof,
            ErrorCode::USER_DEACTIVATION_PASSWORD_REQUIRED,
            fn () => $this->guard->ensureDeletable($user),
        );

        $graceDays = (int) config('qbazaar.account.deletion_grace_period_days', 30);
        $scheduledAt = Carbon::now()->addDays($graceDays);

        DB::transaction(function () use ($user, $reason): void {
            $user->forceFill([
                'status' => UserStatus::PENDING_DELETION,
                'deletion_requested_at' => Carbon::now(),
            ])->save();

            if ($reason !== null && $reason !== '') {
                activity('user')
                    ->performedOn($user)
                    ->causedBy($user)
                    ->event('account_deletion_requested_reason')
                    ->withProperties(['reason' => $reason])
                    ->log('User supplied a reason for deletion');
            }

            $this->refreshTokens->burnAllForUser($user);
            $user->tokens()->delete();
            $this->trustedDevices->forgetAll($user);

            // Pushes must stop when sessions are burned — drop FCM tokens too.
            $user->deviceTokens()->delete();
        });

        // Dispatched after the commit so the job never runs against a request
        // that rolled back. If this dispatch is lost, the daily
        // SweepDueAccountDeletionsJob still picks the account up.
        DeleteAccountJob::dispatch($user->id)->delay($scheduledAt);

        return CarbonImmutable::instance($scheduledAt);
    }
}
