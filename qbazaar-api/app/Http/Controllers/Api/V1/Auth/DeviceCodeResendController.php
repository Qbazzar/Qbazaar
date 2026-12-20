<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\DeviceCodeChannel;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\DeviceResendRequest;
use App\Http\Resources\Api\V1\SignInResponse;
use App\Services\Auth\DeviceChallengeService;
use Illuminate\Http\JsonResponse;

/**
 * @group Auth
 */
class DeviceCodeResendController extends Controller
{
    /**
     * Send the new-device SMS code again
     *
     * Sends a fresh code for a challenge that answered 202, by SMS or email, and
     * keeps the same `challenge_token`. The earlier code stops working. Errors: 401 AUTH_012 unknown or expired challenge,
     * 429 AUTH_006 inside the resend cooldown, 503 AUTH_017 SMS could not be sent.
     *
     * @unauthenticated
     */
    public function __invoke(DeviceResendRequest $request, DeviceChallengeService $challenges): JsonResponse
    {
        $channel = $request->validated('channel');

        $result = $challenges->resend(
            (string) $request->validated('challenge_token'),
            is_string($channel) ? DeviceCodeChannel::from($channel) : null,
        );

        return (new SignInResponse($result))->toResponse();
    }
}
