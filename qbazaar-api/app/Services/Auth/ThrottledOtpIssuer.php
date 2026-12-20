<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Enums\OtpPurpose;
use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Services\Sms\SmsBudget;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Issues a code only when the recipient is outside its resend cooldown and
 * under the hourly ceiling. Every send costs an SMS or an email, so each
 * recipient gets these limits whatever IP or endpoint the request comes from;
 * the route throttles cover the per-IP side.
 */
class ThrottledOtpIssuer
{
    public function __construct(
        private readonly OtpService $otpService,
    ) {}

    /**
     * `$scope` and `$countedRecipients` let several recipients of one person
     * (a phone and an email) share one cooldown and one hourly ceiling, so
     * switching between them cannot multiply the sends.
     *
     * @param list<string> $countedRecipients
     *
     * @throws DomainException AUTH_006 when the recipient is throttled
     */
    public function issue(string $recipient, OtpPurpose $purpose, ?string $scope = null, array $countedRecipients = []): OtpIssueResult
    {
        if (Cache::has($this->cooldownKey($recipient, $purpose, $scope))) {
            throw new DomainException(ErrorCode::AUTH_RATE_LIMITED);
        }

        if ($this->sentLastHour([$recipient, ...$countedRecipients], $purpose) >= (int) config('qbazaar.otp.max_per_hour', 5)) {
            throw new DomainException(ErrorCode::AUTH_RATE_LIMITED);
        }

        $dayKeys = $this->dayCounterKeys($recipient, $purpose, $scope);
        $this->claimDailySlots($dayKeys);

        try {
            $result = $this->otpService->issue($recipient, $purpose);
        } catch (Throwable $e) {
            $this->returnDailySlots($dayKeys);

            throw $e;
        }

        Cache::put($this->cooldownKey($recipient, $purpose, $scope), true, $result->canResendIn);

        return $result;
    }

    /**
     * Takes back a code that never reached the recipient: the cooldown does not
     * keep them waiting, and the failed send does not eat the hourly allowance.
     */
    public function release(string $recipient, OtpPurpose $purpose, ?string $scope = null): void
    {
        $this->otpService->discardActive($recipient, $purpose);
        Cache::forget($this->cooldownKey($recipient, $purpose, $scope));
        $this->returnDailySlots($this->dayCounterKeys($recipient, $purpose, $scope));
    }

    /**
     * One counter per recipient (every route that texts or mails a number
     * shares it, so no route can skip the daily ceiling) and, for sends tied
     * to an account, one for the account.
     *
     * @return array<string, int> counter key => ceiling
     */
    private function dayCounterKeys(string $recipient, OtpPurpose $purpose, ?string $scope): array
    {
        $day = SmsBudget::day();
        $keys = ['otp:day:recipient:' . $day . ':' . sha1($recipient) => (int) config('qbazaar.otp.max_per_day_per_phone', 10)];

        if ($scope !== null) {
            $keys['otp:day:account:' . $day . ':' . $purpose->value . ':' . $scope] = (int) config('qbazaar.otp.max_device_codes_per_day', 10);
        }

        return $keys;
    }

    /**
     * @param array<string, int> $keys
     *
     * @throws DomainException AUTH_006 when a daily ceiling is used up
     */
    private function claimDailySlots(array $keys): void
    {
        $claimed = [];

        foreach ($keys as $key => $ceiling) {
            Cache::add($key, 0, now()->addDay());
            $claimed[$key] = $ceiling;

            if ((int) Cache::increment($key) > $ceiling) {
                $this->returnDailySlots($claimed);

                throw new DomainException(ErrorCode::AUTH_RATE_LIMITED);
            }
        }
    }

    /**
     * @param array<string, int> $keys
     */
    private function returnDailySlots(array $keys): void
    {
        foreach (array_keys($keys) as $key) {
            if ((int) Cache::get($key, 0) > 0) {
                Cache::decrement($key);
            }
        }
    }

    private function cooldownKey(string $recipient, OtpPurpose $purpose, ?string $scope): string
    {
        return 'otp:cooldown:' . $purpose->value . ':' . ($scope ?? $recipient);
    }

    /**
     * @param list<string> $recipients
     */
    private function sentLastHour(array $recipients, OtpPurpose $purpose): int
    {
        return array_sum(array_map(
            fn (string $recipient): int => $this->otpService->countLastHour($recipient, $purpose),
            array_unique($recipients),
        ));
    }
}
