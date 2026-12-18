<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Account;

use App\Actions\Account\UpdateProfileAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Account\UpdateProfileRequest;
use App\Http\Resources\Api\V1\Account\AccountProfileResource;
use App\Models\User;
use App\Services\Demo\DemoAccountGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @group Account
 */
class ProfileController extends Controller
{
    /**
     * Retrieve the signed-in user's profile + privacy settings.
     *
     * @authenticated
     */
    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->authorize('view', $user);

        return response()->json(
            (new AccountProfileResource($user))->toArray($request),
        );
    }

    /**
     * Update the editable subset of the profile (full_name + language).
     * PUT replaces both fields; PATCH changes only the fields sent.
     *
     * @authenticated
     */
    public function update(UpdateProfileRequest $request, UpdateProfileAction $action, DemoAccountGuard $demo): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->authorize('update', $user);

        /** @var array{full_name?: string, language?: string} $payload */
        $payload = $request->validated();

        // The language may change (the page saves it); a shared account keeps its name.
        if (isset($payload['full_name']) && $payload['full_name'] !== $user->full_name) {
            $demo->ensureNotDemo($user);
        }

        $updated = $action->execute($user, $payload);

        return response()->json(
            (new AccountProfileResource($updated))->toArray($request),
        );
    }
}
