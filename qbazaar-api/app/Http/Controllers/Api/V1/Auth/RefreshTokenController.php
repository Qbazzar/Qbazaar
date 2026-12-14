<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\RefreshRequest;
use App\Http\Resources\Api\V1\AuthResponseResource;
use App\Services\Auth\DeviceFingerprintService;
use App\Services\Auth\RefreshTokenService;
use Illuminate\Http\JsonResponse;

/**
 * @group Auth
 */
class RefreshTokenController extends Controller
{
    /**
     * Rotate refresh token
     *
     * Rotates the presented refresh token. The old one is marked used (replay
     * detection kicks in if anyone tries to reuse it later, except for a short
     * window in which the same client repeating the call gets the same pair) and a brand-new
     * access + refresh pair is minted and returned.
     *
     * Failures (expired / invalid / replay) raise a DomainException carrying
     * AUTH_TOKEN_EXPIRED or AUTH_TOKEN_INVALID — see RefreshTokenService.
     *
     * @unauthenticated
     *
     * @response 200 scenario="Success" {
     *   "success": true,
     *   "data": {
     *     "user": { "id": "01HF5KX9Y6XR7Z9R3E0HK2X6FC" },
     *     "tokens": {
     *       "access_token": "2|abcd...",
     *       "refresh_token": "rt_01hf5kx9y6xr7z9r3e0hk2x6fc...",
     *       "token_type": "Bearer",
     *       "expires_in": 900
     *     }
     *   }
     * }
     *
     * @response 429 scenario="Another refresh of the same token is still running, or too many tries" {
     *   "success": false,
     *   "error": {
     *     "code": "AUTH_006",
     *     "message_key": "errors.auth.rate.limited",
     *     "message": "Too many auth requests. Please try again later.",
     *     "details": { "retry_after": 1 }
     *   }
     * }
     *
     * A 429 is temporary: the refresh token is untouched and still valid, so the
     * client must keep its session and try again only after `retry_after`
     * seconds, not straight away.
     *
     * @response 401 scenario="Invalid or expired token" {
     *   "success": false,
     *   "error": {
     *     "code": "AUTH_010",
     *     "message_key": "errors.auth.token.invalid",
     *     "message": "The token is invalid.",
     *     "details": null
     *   }
     * }
     */
    public function __invoke(RefreshRequest $request, RefreshTokenService $service, DeviceFingerprintService $fingerprints): JsonResponse
    {
        $device = $fingerprints->contextFromRequest($request);

        $result = $service->rotate(
            presentedRaw: (string) $request->validated('refresh_token'),
            deviceFingerprint: $device->hash,
            ip: $device->ip,
            deviceLabel: $device->label,
        );

        return response()->json(
            (new AuthResponseResource($result['user'], $result['tokens']))->toArray(),
        );
    }
}
