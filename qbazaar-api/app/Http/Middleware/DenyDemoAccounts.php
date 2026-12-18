<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Services\Demo\DemoAccountGuard;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the shared demo staff accounts away from the actions that would
 * change the account itself (profile, password, two-factor), reach every
 * member (broadcasts) or touch the platform setup (settings, integrations,
 * roles, impersonation): their password is public, and a permission matrix
 * edited later must not hand them these.
 */
class DenyDemoAccounts
{
    public function __construct(
        private readonly DemoAccountGuard $demo,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->demo->isDemo($request->user())) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            throw new DomainException(ErrorCode::ACCOUNT_DEMO_PROTECTED);
        }

        // A page cannot send them back to where they came from, only refuse.
        abort_if($request->isMethodSafe(), 403, (string) __('admin.demo.hidden'));

        return back()->with('error', __('admin.demo.restricted'));
    }
}
