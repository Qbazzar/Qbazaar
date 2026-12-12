<?php

declare(strict_types=1);

namespace App\Services\Sms;

use App\Models\User;

/**
 * Demo accounts have made-up emails and phone numbers; a real email would
 * bounce (hurting the sender reputation) and a real SMS costs money and could
 * reach a stranger. Mail and SMS both ask this one class.
 */
class DemoRecipientGuard
{
    /** Only an explicit false, 0, off or no turns it off; empty or missing keeps it on. */
    public static function switchedOn(mixed $raw): bool
    {
        return ! in_array(strtolower(trim((string) $raw)), ['false', '0', 'off', 'no'], true);
    }

    public function enabled(): bool
    {
        return config('services.demo_guard.enabled', true) !== false && $this->domains() !== [];
    }

    public function isDemoEmail(string $address): bool
    {
        if (! $this->enabled()) {
            return false;
        }

        $domain = strtolower(substr((string) strrchr($address, '@'), 1));

        return in_array($domain, $this->domains(), true);
    }

    public function isDemoPhone(string $phone): bool
    {
        if (! $this->enabled()) {
            return false;
        }

        return User::query()
            ->withTrashed()
            ->where('phone', $phone)
            ->where(function ($query): void {
                foreach ($this->domains() as $domain) {
                    $query->orWhere('email', 'like', '%@' . $domain);
                }
            })
            ->exists();
    }

    /**
     * @return list<string>
     */
    private function domains(): array
    {
        return array_values(array_filter(array_map(
            fn (mixed $d): string => strtolower(trim((string) $d)),
            (array) config('services.demo_guard.email_domains', []),
        )));
    }
}
