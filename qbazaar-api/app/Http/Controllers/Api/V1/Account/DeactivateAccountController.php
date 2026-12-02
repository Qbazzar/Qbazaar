<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Account;

use App\Actions\Account\DeactivateAccountAction;
use App\Exceptions\ErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Account\DeactivateAccountRequest;
use App\Models\User;
use App\Services\Account\StepUpVerifier;
use Illuminate\Http\Response;

/**
 * @group Account
 */
class DeactivateAccountController extends Controller
{
    /**
     * Soft-disable the signed-in user's account.
     *
     * Confirmed with the password (USER_005 when wrong) or with the code
     * from POST /account/reauth-code (ACCOUNT_001 when wrong, expired or
     * spent); accounts without a password must use the code. Then the action
     * flips `status → DEACTIVATED` and burns every refresh token, Sanctum
     * PAT and device token. The user can self-reactivate by logging in again
     * within the grace window (the Login flow handles that path).
     *
     * @authenticated
     *
     * @response 204 scenario="Deactivated" {}
     * @response 422 scenario="Wrong password" {"success": false, "error": {"code": "USER_005"}}
     * @response 422 scenario="Wrong, expired or spent code" {"success": false, "error": {"code": "ACCOUNT_001"}}
     */
    public function __invoke(DeactivateAccountRequest $request, DeactivateAccountAction $action, StepUpVerifier $stepUp): Response
    {
        /** @var User $user */
        $user = $request->user();

        $this->authorize('deactivate', $user);

        $stepUp->verify($user, $request->stepUpProof(), ErrorCode::USER_DEACTIVATION_PASSWORD_REQUIRED);

        $action->execute($user, $request->validated('reason'));

        return response()->noContent();
    }
}
