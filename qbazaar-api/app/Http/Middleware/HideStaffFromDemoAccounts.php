<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Demo\DemoAccountGuard;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A shared demo staff account may open member pages, but not those of
 * staff (the super admin included) or of the other demo accounts.
 */
class HideStaffFromDemoAccounts
{
    public function __construct(
        private readonly DemoAccountGuard $demo,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $target = $request->route('user');

        if ($this->demo->isDemo($request->user()) && $target instanceof User && ($target->isStaff() || $target->is_demo)) {
            abort(403, (string) __('admin.demo.hidden'));
        }

        return $next($request);
    }
}
