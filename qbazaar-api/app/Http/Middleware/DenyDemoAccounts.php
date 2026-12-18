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
 *
 * With the `scope` parameter it is the panel-wide fence instead: demo staff
 * may read everything their role shows, but may only act on ad moderation,
 * report handling and support replies.
 */
class DenyDemoAccounts
{
    /** Route names and name endings a demo staff account may send changes to. */
    private const array ALLOWED_ACTIONS = [
        'admin.ads.approve', 'admin.ads.reject',
        'admin.moderation.queue.approve', 'admin.moderation.queue.reject',
        'admin.reports.resolve', 'admin.reports.dismiss', 'admin.reports.action', 'admin.reports.assign',
        'admin.reports.unassign', 'admin.reports.escalate', 'admin.reports.bulk-dismiss',
        'admin.support.reply', 'admin.support.status', 'admin.support.assign', 'admin.support.unassign',
        'admin.logout', 'admin.inbox.read-all', 'admin.inbox.open',
    ];

    public function __construct(
        private readonly DemoAccountGuard $demo,
    ) {}

    public function handle(Request $request, Closure $next, ?string $scope = null): Response
    {
        if (! $this->demo->isDemo($request->user()) || ($scope !== null && $this->isAllowed($request))) {
            return $next($request);
        }

        if ($request->expectsJson() || $request->is('api/*')) {
            throw new DomainException(ErrorCode::ACCOUNT_DEMO_PROTECTED);
        }

        // A page cannot send them back to where they came from, only refuse.
        abort_if($request->isMethodSafe(), 403, (string) __('admin.demo.hidden'));

        return back()->with('error', __('admin.demo.restricted'));
    }

    private function isAllowed(Request $request): bool
    {
        return $request->isMethodSafe() || in_array($request->route()?->getName(), self::ALLOWED_ACTIONS, true);
    }
}
