<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Enums\OtpPurpose;
use App\Enums\SmsProvider;
use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Models\User;
use App\Notifications\OtpNotification;
use App\Services\Sms\SmsDriverManager;
use App\Services\Sms\SmsSendException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Holds a sign-in from an unknown device until the account's phone proves it
 * with an SMS code. The pending sign-in lives in the cache under the hash of
 * an opaque token, so a leaked cache dump cannot be replayed as a token.
 */
class DeviceChallengeService
{
    public function __construct(
        private readonly ThrottledOtpIssuer $issuer,
        private readonly SmsDriverManager $drivers,
    ) {}

    /**
     * @throws DomainException AUTH_006 when the phone is inside its SMS cooldown,
     *                         AUTH_017 when the code could not be sent
     */
    public function start(User $user, DeviceContext $device): DeviceChallenge
    {
        $token = Str::random(64);
        $challenge = $this->sendCode($user, $token);

        $this->remember($token, $user->id, $device);

        return $challenge;
    }

    /**
     * Texts a fresh code for a challenge that is still open and gives it a
     * new lifetime. The token stays the same.
     *
     * @throws DomainException AUTH_012 unknown or expired token, AUTH_006 inside the cooldown,
     *                         AUTH_017 when the code could not be sent
     */
    public function resend(string $token): SignInResult
    {
        $pending = $this->resolve($token);

        /** @var User|null $user */
        $user = User::query()->find($pending->userId);

        if ($user === null) {
            throw new DomainException(ErrorCode::AUTH_DEVICE_CHALLENGE_INVALID);
        }

        $challenge = $this->sendCode($user, $token);
        $this->remember($token, $user->id, $pending->device);

        return SignInResult::challenged($user, $challenge);
    }

    /**
     * The sign-in stays closed when the text cannot go out: the code is taken
     * back and the caller gets a clear 503 instead of a challenge nobody can
     * answer. Outside local work the log driver sends nothing, so it counts
     * as "cannot send" too.
     */
    private function sendCode(User $user, string $token): DeviceChallenge
    {
        if (app()->isProduction() && $this->drivers->resolve()->provider() === SmsProvider::LOG) {
            throw new DomainException(ErrorCode::AUTH_DEVICE_SMS_UNAVAILABLE);
        }

        $otp = $this->issuer->issue($user->phone, OtpPurpose::NEW_DEVICE);

        try {
            $user->notifyNow(new OtpNotification(
                phone: $user->phone,
                code: $otp->rawCode,
                expiresInSeconds: $otp->expiresIn,
                purpose: OtpPurpose::NEW_DEVICE,
                reportFailure: true,
            ));
        } catch (SmsSendException) {
            $this->issuer->release($user->phone, OtpPurpose::NEW_DEVICE);

            throw new DomainException(ErrorCode::AUTH_DEVICE_SMS_UNAVAILABLE);
        }

        return new DeviceChallenge(
            token: $token,
            maskedPhone: $this->mask($user->phone),
            expiresIn: min($otp->expiresIn, $this->ttlSeconds()),
            canResendIn: $otp->canResendIn,
        );
    }

    private function remember(string $token, string $userId, DeviceContext $device): void
    {
        Cache::put($this->key($token), [
            'user_id' => $userId,
            'device_hash' => $device->hash,
            'device_label' => $device->label,
            'ip' => $device->ip,
        ], $this->ttlSeconds());
    }

    private function ttlSeconds(): int
    {
        return (int) config('qbazaar.auth.new_device_check.challenge_ttl_minutes') * 60;
    }

    /**
     * @throws DomainException AUTH_012 when the token is unknown or expired
     */
    public function resolve(string $token): PendingDeviceChallenge
    {
        $pending = Cache::get($this->key($token));

        if (! is_array($pending)) {
            throw new DomainException(ErrorCode::AUTH_DEVICE_CHALLENGE_INVALID);
        }

        return new PendingDeviceChallenge(
            userId: (string) $pending['user_id'],
            device: new DeviceContext(
                hash: (string) $pending['device_hash'],
                label: (string) $pending['device_label'],
                ip: (string) $pending['ip'],
            ),
        );
    }

    public function forget(string $token): void
    {
        Cache::forget($this->key($token));
    }

    private function key(string $token): string
    {
        return 'auth:device-challenge:' . hash('sha256', $token);
    }

    private function mask(string $phone): string
    {
        return substr($phone, 0, 4) . str_repeat('*', max(0, strlen($phone) - 7)) . substr($phone, -3);
    }
}
