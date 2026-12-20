<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\OtpPurpose;
use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Services\Auth\AccountFinder;
use App\Services\Auth\DeviceContext;
use App\Services\Auth\OtpService;
use App\Services\Auth\SignInResult;
use App\Support\IdentifierNormalizer;

/**
 * Proves the email code, then signs the owner in, or signs them up when no
 * account uses the address yet.
 *
 * An unknown address without sign-up details gets AUTH_011 only after the
 * code checks out, and the code is left unspent so the client can come back
 * with the details and the same code. A phone number already in use gets
 * AUTH_008 the same way: only after the code, which stays unspent.
 */
class VerifyEmailSignInCodeAction
{
    public function __construct(
        private readonly OtpService $otpService,
        private readonly AccountFinder $accounts,
        private readonly RegisterUserAction $registerUser,
        private readonly CompleteSignInAction $completeSignIn,
        private readonly ConfirmEmailOwnershipAction $confirmEmailOwnership,
        private readonly ReleaseUnverifiedPhoneAction $releasePhone,
    ) {}

    /**
     * @param array{full_name: string, phone: string, account_type: string, language?: string}|null $registration
     *
     * @throws DomainException
     */
    public function execute(string $email, string $code, ?array $registration, DeviceContext $device): SignInResult
    {
        $email = IdentifierNormalizer::normalize($email);

        $user = $this->accounts->byEmail($email);

        if ($user === null && $registration === null) {
            $this->otpService->verify($email, $code, OtpPurpose::EMAIL_SIGN_IN, consume: false);

            throw new DomainException(ErrorCode::AUTH_REGISTRATION_REQUIRED, details: ['email' => $email]);
        }

        if ($user === null) {
            $this->otpService->verify($email, $code, OtpPurpose::EMAIL_SIGN_IN, consume: false);

            if ($this->releasePhone->isVerifiedElsewhere($registration['phone'])) {
                throw new DomainException(ErrorCode::AUTH_PHONE_EXISTS);
            }
        }

        $this->otpService->verify($email, $code, OtpPurpose::EMAIL_SIGN_IN);

        if ($user === null) {
            $created = $this->registerUser->execute([...$registration, 'email' => $email], $device, emailVerified: true);

            return SignInResult::registered($created['user'], $created['tokens']);
        }

        $takenOver = $this->confirmEmailOwnership->execute($user);

        return $this->completeSignIn->execute($user, $device, $takenOver);
    }
}
