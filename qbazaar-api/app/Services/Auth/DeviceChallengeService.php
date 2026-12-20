<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Enums\DeviceCodeChannel;
use App\Enums\OtpPurpose;
use App\Enums\SmsProvider;
use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Models\User;
use App\Notifications\NewDeviceEmailCodeNotification;
use App\Notifications\OtpNotification;
use App\Services\Sms\SmsBudget;
use App\Services\Sms\SmsDriverManager;
use App\Services\Sms\SmsSendException;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Holds a sign-in from an unknown device until the account proves it with a
 * code sent to a destination it has already verified: its phone by SMS, or
 * its email. The pending sign-in lives in the cache under the hash of an
 * opaque token, so a leaked cache dump cannot be replayed as a token.
 *
 * Both sends happen on the spot. When the preferred channel cannot send, the
 * other verified one is tried; when none can, the sign-in stays closed.
 */
class DeviceChallengeService
{
    public function __construct(
        private readonly ThrottledOtpIssuer $issuer,
        private readonly OtpService $otpService,
        private readonly SmsDriverManager $drivers,
        private readonly SmsBudget $smsBudget,
    ) {}

    /**
     * @throws DomainException AUTH_018 no verified phone or email, AUTH_006 inside the cooldown,
     *                         AUTH_017 when no channel could send the code
     */
    public function start(User $user, DeviceContext $device): DeviceChallenge
    {
        $channels = $this->availableChannels($user);

        if ($channels === []) {
            throw new DomainException(ErrorCode::AUTH_DEVICE_NO_CHANNEL);
        }

        $token = Str::random(64);
        $challenge = $this->deliver($user, $token, $channels[0], fallback: true);

        $this->remember($token, $user->id, $device, $challenge->channel);

        return $challenge;
    }

    /**
     * Sends a fresh code for a challenge that is still open, by the same
     * channel or by `$requested`, and gives it a new lifetime. The token stays
     * the same and the earlier code stops working.
     *
     * @throws DomainException AUTH_012 unknown or expired token, AUTH_006 inside the cooldown,
     *                         AUTH_017 when the code could not be sent, VALIDATION_FAILED for a channel the account lacks
     */
    public function resend(string $token, ?DeviceCodeChannel $requested = null): SignInResult
    {
        return $this->locked($token, fn (): SignInResult => $this->resendLocked($token, $requested));
    }

    /**
     * Runs `$work` while no other request holds this challenge, so a resend
     * cannot write the challenge back after a verify has just closed it.
     *
     * @template T
     *
     * @param Closure(): T $work
     *
     * @return T
     *
     * @throws DomainException REQUEST_IN_PROGRESS when the challenge stays busy
     */
    public function locked(string $token, Closure $work): mixed
    {
        try {
            return Cache::lock('auth:device-challenge-lock:' . hash('sha256', $token), 30)->block(3, $work);
        } catch (LockTimeoutException) {
            throw new DomainException(ErrorCode::REQUEST_IN_PROGRESS);
        }
    }

    private function resendLocked(string $token, ?DeviceCodeChannel $requested): SignInResult
    {
        $pending = $this->resolve($token);
        $user = $this->userOf($pending);
        $available = $this->availableChannels($user);

        if ($requested !== null && ! in_array($requested, $available, true)) {
            throw new DomainException(ErrorCode::VALIDATION_FAILED, details: ['channel' => [__('auth.device_code.channel_unavailable')]]);
        }

        $preferred = $requested ?? (in_array($pending->channel, $available, true) ? $pending->channel : ($available[0] ?? null));

        if ($preferred === null) {
            throw new DomainException(ErrorCode::AUTH_DEVICE_NO_CHANNEL);
        }

        $this->claimResend($token);

        try {
            $challenge = $this->deliver($user, $token, $preferred, fallback: $requested === null);
        } catch (Throwable $e) {
            // A code that never left must not use up one of the challenge's resends.
            Cache::decrement($this->resendKey($token));

            throw $e;
        }

        $this->remember($token, $user->id, $pending->device, $challenge->channel);

        return SignInResult::challenged($user, $challenge);
    }

    /**
     * Every resend renews the challenge, so without a cap of its own one token
     * could be kept alive and resent for as long as the hourly ceiling allows.
     *
     * @throws DomainException AUTH_006 when the challenge has used its resends
     */
    private function claimResend(string $token): void
    {
        $key = $this->resendKey($token);

        Cache::add($key, 0, $this->ttlSeconds() * 2);

        if ((int) Cache::increment($key) > (int) config('qbazaar.otp.max_device_resends', 5)) {
            throw new DomainException(ErrorCode::AUTH_RATE_LIMITED);
        }
    }

    private function resendKey(string $token): string
    {
        return 'auth:device-resends:' . hash('sha256', $token);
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
                stable: (bool) ($pending['stable'] ?? false),
            ),
            channel: DeviceCodeChannel::tryFrom((string) ($pending['channel'] ?? '')) ?? DeviceCodeChannel::SMS,
        );
    }

    public function forget(string $token): void
    {
        Cache::forget($this->key($token));
    }

    /**
     * Where a code for this channel is stored and checked: the account's own
     * verified phone or email, never anything the caller supplied.
     */
    public function recipientFor(User $user, DeviceCodeChannel $channel): string
    {
        return $channel === DeviceCodeChannel::SMS ? (string) $user->phone : strtolower($user->email);
    }

    /**
     * Verified destinations only, SMS first.
     *
     * @return list<DeviceCodeChannel>
     */
    public function availableChannels(User $user): array
    {
        $channels = [];

        if ($user->phone_verified && (string) $user->phone !== '') {
            $channels[] = DeviceCodeChannel::SMS;
        }

        if ($user->email_verified && $user->email !== '') {
            $channels[] = DeviceCodeChannel::EMAIL;
        }

        return $channels;
    }

    /**
     * @throws DomainException
     */
    private function userOf(PendingDeviceChallenge $pending): User
    {
        /** @var User|null $user */
        $user = User::query()->find($pending->userId);

        return $user ?? throw new DomainException(ErrorCode::AUTH_DEVICE_CHALLENGE_INVALID);
    }

    /**
     * Tries the preferred channel, then (when allowed) the other verified one.
     * A channel that cannot send gives its code back before the next is tried.
     */
    private function deliver(User $user, string $token, DeviceCodeChannel $preferred, bool $fallback): DeviceChallenge
    {
        $available = $this->availableChannels($user);
        $order = $fallback
            ? [$preferred, ...array_values(array_filter($available, fn (DeviceCodeChannel $c): bool => $c !== $preferred))]
            : [$preferred];

        foreach ($order as $channel) {
            $otp = $this->attempt($user, $channel);

            if ($otp !== null) {
                return $this->challengeFor($user, $token, $channel, $available, $otp);
            }
        }

        throw new DomainException(ErrorCode::AUTH_DEVICE_SMS_UNAVAILABLE);
    }

    private function attempt(User $user, DeviceCodeChannel $channel): ?OtpIssueResult
    {
        if (! $this->canSend($channel)) {
            return null;
        }

        $recipients = array_map(fn (DeviceCodeChannel $c): string => $this->recipientFor($user, $c), $this->availableChannels($user));
        $recipient = $this->recipientFor($user, $channel);
        $otp = $this->issuer->issue($recipient, OtpPurpose::NEW_DEVICE, $user->id, $recipients);

        if ($this->send($user, $channel, $otp)) {
            // Only the code that was just sent may be answered; the others die
            // once it is out, so a failed switch leaves the old code alive.
            foreach (array_diff($recipients, [$recipient]) as $other) {
                $this->otpService->expireAllFor($other, OtpPurpose::NEW_DEVICE);
            }

            return $otp;
        }

        $this->issuer->release($recipient, OtpPurpose::NEW_DEVICE, $user->id);

        return null;
    }

    /**
     * Outside local work the log driver and the log / array mailers send
     * nothing, so they count as "cannot send".
     */
    private function canSend(DeviceCodeChannel $channel): bool
    {
        if ($channel === DeviceCodeChannel::SMS && ! $this->smsBudget->isOpen()) {
            return false;
        }

        if (! app()->isProduction()) {
            return true;
        }

        return $channel === DeviceCodeChannel::SMS
            ? $this->drivers->resolve()->provider() !== SmsProvider::LOG
            : ! in_array(config('mail.default'), ['log', 'array'], true);
    }

    private function send(User $user, DeviceCodeChannel $channel, OtpIssueResult $otp): bool
    {
        try {
            $user->notifyNow($channel === DeviceCodeChannel::SMS
                ? new OtpNotification((string) $user->phone, $otp->rawCode, $otp->expiresIn, OtpPurpose::NEW_DEVICE, reportFailure: true)
                : new NewDeviceEmailCodeNotification($otp->rawCode, $otp->expiresIn));
        } catch (SmsSendException) {
            return false;
        } catch (Throwable $e) {
            // The mailer's message can carry the address; keep only the fact.
            Log::warning('auth.device_code_send_failed', ['channel' => $channel->value, 'exception' => $e::class]);

            return false;
        }

        return true;
    }

    /**
     * @param list<DeviceCodeChannel> $available
     */
    private function challengeFor(User $user, string $token, DeviceCodeChannel $channel, array $available, OtpIssueResult $otp): DeviceChallenge
    {
        $destinations = [];

        foreach ($available as $option) {
            $destinations[$option->value] = $this->mask($user, $option);
        }

        return new DeviceChallenge(
            token: $token,
            channel: $channel,
            maskedDestination: $this->mask($user, $channel),
            destinations: $destinations,
            expiresIn: min($otp->expiresIn, $this->ttlSeconds()),
            canResendIn: $otp->canResendIn,
        );
    }

    private function remember(string $token, string $userId, DeviceContext $device, DeviceCodeChannel $channel): void
    {
        Cache::put($this->key($token), [
            'user_id' => $userId,
            'device_hash' => $device->hash,
            'device_label' => $device->label,
            'ip' => $device->ip,
            'stable' => $device->stable,
            'channel' => $channel->value,
        ], $this->ttlSeconds());
    }

    private function ttlSeconds(): int
    {
        return (int) config('qbazaar.auth.new_device_check.challenge_ttl_minutes') * 60;
    }

    private function key(string $token): string
    {
        return 'auth:device-challenge:' . hash('sha256', $token);
    }

    private function mask(User $user, DeviceCodeChannel $channel): string
    {
        if ($channel === DeviceCodeChannel::SMS) {
            $phone = (string) $user->phone;

            return substr($phone, 0, 4) . str_repeat('*', max(0, strlen($phone) - 7)) . substr($phone, -3);
        }

        [$local, $domain] = explode('@', $user->email, 2) + [1 => ''];

        return mb_substr($local, 0, 1) . '***@' . $domain;
    }
}
