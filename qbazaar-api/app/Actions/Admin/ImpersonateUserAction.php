<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Models\User;
use App\Services\Admin\AdminAuditLogger;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Starts a borrowed session: records the staff member's reason and returns a
 * one-time code. The web app trades the code for the short-lived token
 * (ExchangeImpersonationCodeAction), so no bearer token ever travels in a URL.
 */
class ImpersonateUserAction
{
    public const CODE_CACHE_PREFIX = 'impersonation:code:';

    public function __construct(private readonly AdminAuditLogger $audit) {}

    public function execute(User $admin, User $user, string $reason, ?string $ip): string
    {
        $code = Str::random(64);

        // Only a hash is stored: a cache dump must not yield a usable code.
        Cache::put(
            self::CODE_CACHE_PREFIX . hash('sha256', $code),
            ['admin_id' => $admin->getKey(), 'user_id' => $user->getKey()],
            now()->addSeconds((int) config('qbazaar.admin.impersonation_code_ttl_seconds')),
        );

        $this->audit->record($admin, 'admin.users.impersonated', $user, [
            'reason' => $reason,
            'ip' => $ip,
        ]);

        return $code;
    }
}
