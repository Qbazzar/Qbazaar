<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Payments\PaymentsSwitch;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses a money-moving route (buy a promotion, settle, withdraw, add a
 * payout account) with 403 PAYMENTS_DISABLED while the payments switch is
 * off. Read routes stay open on purpose, so old data and older app builds
 * keep working.
 */
class EnsurePaymentsEnabled
{
    public function __construct(
        private readonly PaymentsSwitch $payments,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->payments->assertEnabled();

        return $next($request);
    }
}
