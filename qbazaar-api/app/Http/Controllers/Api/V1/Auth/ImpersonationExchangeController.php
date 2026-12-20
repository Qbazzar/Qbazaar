<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Admin\ExchangeImpersonationCodeAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\ImpersonationExchangeRequest;
use Illuminate\Http\JsonResponse;

/**
 * @group Auth
 */
class ImpersonationExchangeController extends Controller
{
    /**
     * Exchange an admin-panel hand-off code for a borrowed session
     *
     * Staff tooling only. The code is single use and lives one minute; the
     * token it returns can read but not change anything, and expires on its own.
     *
     * @unauthenticated
     */
    public function __invoke(ImpersonationExchangeRequest $request, ExchangeImpersonationCodeAction $exchange): JsonResponse
    {
        $token = $exchange->execute((string) $request->validated('code'), $request->ip());

        return response()->json([
            'access_token' => $token->plainTextToken,
            'expires_in' => (int) config('qbazaar.admin.impersonation_ttl_minutes') * 60,
        ]);
    }
}
