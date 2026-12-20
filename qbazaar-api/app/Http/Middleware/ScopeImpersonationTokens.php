<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Actions\Admin\ExchangeImpersonationCodeAction as Impersonation;
use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Models\User;
use App\Services\Admin\AdminAuditLogger;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps a borrowed (impersonation) session to looking around: it may read,
 * except private conversations and the account's security and export pages,
 * and it may sign out. Every request made with it is written to the admin
 * audit log under the staff member who started it.
 */
class ScopeImpersonationTokens
{
    /** Reads that stay closed to a borrowed session. */
    private const array CLOSED_READS = [
        'api/v1/conversations*',
        'api/v1/account/sessions*',
        'api/v1/account/data-export*',
        'api/v1/account/notifications*',
        'api/v1/account/bank-accounts*',
        'api/v1/account/wallet*',
    ];

    public function __construct(private readonly AdminAuditLogger $audit) {}

    public function handle(Request $request, Closure $next): Response
    {
        $member = $request->user('sanctum');
        $token = $member instanceof User ? $member->currentAccessToken() : null;

        if (! $token instanceof PersonalAccessToken || $token->name !== Impersonation::TOKEN_NAME) {
            return $next($request);
        }

        $allowed = $this->isAllowed($request);
        $response = $allowed ? $next($request) : null;
        $status = $response?->getStatusCode() ?? Response::HTTP_FORBIDDEN;

        $this->record($request, $token, $status);

        if ($response === null) {
            throw new DomainException(ErrorCode::FORBIDDEN);
        }

        return $response;
    }

    private function isAllowed(Request $request): bool
    {
        if ($request->is('api/v1/auth/logout')) {
            return true;
        }

        return $request->isMethodSafe() && ! $request->is(...self::CLOSED_READS);
    }

    private function record(Request $request, PersonalAccessToken $token, int $status): void
    {
        $adminId = $this->staffId($token);
        $admin = $adminId === null ? null : User::query()->find($adminId);

        if (! $admin instanceof User) {
            return;
        }

        $this->audit->record($admin, 'admin.impersonation.request', $token->tokenable, [
            'method' => $request->method(),
            'route' => $request->route()?->uri() ?? $request->path(),
            'status' => $status,
            'token_id' => $token->getKey(),
        ]);
    }

    private function staffId(PersonalAccessToken $token): ?string
    {
        foreach ((array) $token->abilities as $ability) {
            if (is_string($ability) && str_starts_with($ability, Impersonation::STAFF_ABILITY_PREFIX)) {
                return substr($ability, strlen(Impersonation::STAFF_ABILITY_PREFIX));
            }
        }

        return null;
    }
}
