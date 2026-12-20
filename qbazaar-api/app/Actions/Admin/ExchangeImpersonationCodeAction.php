<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\UserStatus;
use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Models\User;
use App\Services\Admin\AdminAuditLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\NewAccessToken;

/**
 * Trades the one-time code from ImpersonateUserAction for the borrowed
 * session's access token. The token can only read (see ScopeImpersonationTokens)
 * and carries the staff member's id, so every request made with it is
 * attributed to them. No refresh token is issued.
 */
class ExchangeImpersonationCodeAction
{
    public const TOKEN_NAME = 'impersonation';

    public const ABILITY = 'impersonation';

    public const STAFF_ABILITY_PREFIX = 'by:';

    public function __construct(private readonly AdminAuditLogger $audit) {}

    public function execute(string $code, ?string $ip): NewAccessToken
    {
        [$admin, $user] = $this->redeem($code);

        $expiresAt = Carbon::now()->addMinutes((int) config('qbazaar.admin.impersonation_ttl_minutes'));
        $token = $user->createToken(
            self::TOKEN_NAME,
            [self::ABILITY, self::STAFF_ABILITY_PREFIX . $admin->getKey()],
            $expiresAt,
        );
        $token->accessToken->forceFill(['ip_address' => $ip, 'device_label' => self::TOKEN_NAME])->save();

        $this->audit->record($admin, 'admin.users.impersonation_started', $user, [
            'token_id' => $token->accessToken->getKey(),
            'expires_at' => $expiresAt->toIso8601String(),
            'ip' => $ip,
        ]);

        return $token;
    }

    /**
     * @return array{0: User, 1: User}
     */
    private function redeem(string $code): array
    {
        $key = ImpersonateUserAction::CODE_CACHE_PREFIX . hash('sha256', $code);

        // add() is atomic, so two simultaneous exchanges cannot both win.
        $first = Cache::add($key . ':used', true, 300);
        $grant = $first ? Cache::pull($key) : null;

        $admin = is_array($grant) ? User::find($grant['admin_id']) : null;
        $user = is_array($grant) ? User::find($grant['user_id']) : null;

        if (! $admin instanceof User || ! $user instanceof User
            || ! $admin->isStaff() || ! $admin->can('users.impersonate')
            || $user->isStaff() || $user->status !== UserStatus::ACTIVE) {
            throw new DomainException(ErrorCode::AUTH_TOKEN_INVALID);
        }

        return [$admin, $user];
    }
}
