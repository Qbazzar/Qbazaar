<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\OtpPurpose;
use App\Exceptions\DomainException;
use App\Notifications\Channels\SmsChannel;
use App\Notifications\OtpNotification;
use App\Services\Auth\AccountFinder;
use App\Services\Auth\OtpIssueResult;
use App\Services\Auth\ThrottledOtpIssuer;
use App\Services\Sms\SmsBudget;
use App\Support\IdentifierNormalizer;
use Illuminate\Support\Facades\Notification;

/**
 * Issues a phone-verification code and sends it by SMS. /send-otp and
 * /resend-otp share the same per-phone cooldown and hourly ceiling, so one
 * cannot be used to get around the other.
 */
class SendOtpAction
{
    public function __construct(
        private readonly ThrottledOtpIssuer $issuer,
        private readonly AccountFinder $accounts,
        private readonly SmsBudget $budget,
    ) {}

    /**
     * @throws DomainException
     */
    public function execute(string $phone, OtpPurpose $purpose = OtpPurpose::PHONE_VERIFICATION): OtpIssueResult
    {
        // Refused up front: a queued SMS that is blocked later would leave the caller waiting for nothing.
        $this->budget->ensureOpen();

        $phone = IdentifierNormalizer::normalize($phone);

        $result = $this->issuer->issue($phone, $purpose);

        // A registered owner only changes the SMS locale; delivery always goes
        // to the phone number itself.
        $user = $this->accounts->byPhone($phone);

        $notification = new OtpNotification(
            phone: $phone,
            code: $result->rawCode,
            expiresInSeconds: $result->expiresIn,
            purpose: $purpose,
        );

        if ($user !== null) {
            $user->notify($notification);

            return $result;
        }

        Notification::route(SmsChannel::class, $phone)->notify($notification);

        return $result;
    }
}
