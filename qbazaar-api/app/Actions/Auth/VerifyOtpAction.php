<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Services\Auth\AccountFinder;
use App\Services\Auth\OtpService;
use App\Support\IdentifierNormalizer;

/**
 * Verifies a presented OTP and — if a User row matches the phone — flips
 * `phone_verified` to true. The OTP itself is consumed regardless so it can't
 * be replayed.
 *
 * Phone-less (anonymous) verification is supported: if no User owns the
 * phone, the verification still succeeds (the caller is probably a
 * registration flow that hasn't created the user yet). We simply return
 * `phoneVerified = true` for the requester to act on.
 */
class VerifyOtpAction
{
    public function __construct(
        private readonly OtpService $otpService,
        private readonly AccountFinder $accounts,
    ) {}

    public function execute(string $phone, string $code): VerifyOtpResult
    {
        $phone = IdentifierNormalizer::normalize($phone);

        $this->otpService->verify($phone, $code);

        $user = $this->accounts->byPhone($phone);

        if ($user !== null && ! $user->phone_verified) {
            $user->forceFill(['phone_verified' => true])->save();
        }

        return new VerifyOtpResult(phoneVerified: true);
    }
}
