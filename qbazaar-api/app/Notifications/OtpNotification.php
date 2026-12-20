<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\Language;
use App\Enums\OtpPurpose;
use App\Enums\QueueName;
use App\Enums\SmsPurpose;
use App\Models\User;
use App\Notifications\Channels\SmsChannel;
use App\Services\Sms\OutboundSms;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Delivers a phone-verification OTP by SMS only.
 *
 * The code proves possession of the phone number, so it must never travel
 * over any other channel: emailing it to the account that claims the number
 * would let anyone verify a phone they do not own.
 *
 * It rides its own queue with a short retry ladder: a code is useless after a
 * few minutes, so waiting 15 minutes for a retry (the general ladder) is
 * pointless, and it must never queue behind bulk notifications.
 */
class OtpNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 20;

    /** @var list<int> */
    public array $backoff = [2, 5];

    public function __construct(
        public readonly string $phone,
        public readonly string $code,
        public readonly int $expiresInSeconds,
        public readonly OtpPurpose $purpose = OtpPurpose::PHONE_VERIFICATION,
        // A sign-in waits on this code, so a send that fails must surface
        // to the caller instead of being recorded and forgotten.
        public readonly bool $reportFailure = false,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return [SmsChannel::class];
    }

    /**
     * @return array<string, string>
     */
    public function viaQueues(): array
    {
        return [SmsChannel::class => QueueName::OTP->value];
    }

    public function routeNotificationForSms(object $notifiable): string
    {
        return $this->phone;
    }

    public function toSms(object $notifiable): OutboundSms
    {
        return new OutboundSms(
            body: __($this->purpose === OtpPurpose::NEW_DEVICE ? 'auth.otp.sms.device_body' : 'auth.otp.sms.body', [
                'code' => $this->code,
                'minutes' => (int) ceil($this->expiresInSeconds / 60),
            ], $this->resolveLocale($notifiable)),
            purpose: SmsPurpose::forOtp($this->purpose),
        );
    }

    private function resolveLocale(object $notifiable): string
    {
        if ($notifiable instanceof User && $notifiable->language instanceof Language) {
            return $notifiable->language->value;
        }

        return (string) config('qbazaar.default_language', 'ar');
    }
}
