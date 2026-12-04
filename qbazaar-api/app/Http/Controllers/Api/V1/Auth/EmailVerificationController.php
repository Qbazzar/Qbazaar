<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Symfony\Component\HttpFoundation\Response;

/**
 * Email-verification endpoints.
 *
 *  - `send()`  — POST, auth:sanctum required. (Re)issues the verification mail.
 *    Returns 202; idempotent: if the user is already verified we still 202
 *    (with a different message_key) so the UI doesn't have to special-case.
 *  - `verify()` — GET, signed URL middleware verifies the signature.
 *    Idempotent: already-verified users still get 200, NOT 410. We treat 410
 *    only for genuinely-invalid signatures (caught by the signed middleware
 *    itself before this method runs). Marking the address verified also
 *    takes a session of the same account.
 *
 * @group Auth
 */
class EmailVerificationController extends Controller
{
    /**
     * (Re)send the email-verification link
     *
     * @authenticated
     *
     * @response 202 scenario="Sent" {
     *   "success": true,
     *   "data": { "message_key": "messages.auth.email_verification_sent" }
     * }
     *
     * @response 202 scenario="Already verified" {
     *   "success": true,
     *   "data": { "message_key": "messages.auth.email_already_verified" }
     * }
     */
    public function send(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return response()->json(
                ['message_key' => 'messages.auth.email_already_verified'],
                Response::HTTP_ACCEPTED,
            );
        }

        $user->sendEmailVerificationNotification();

        return response()->json(
            ['message_key' => 'messages.auth.email_verification_sent'],
            Response::HTTP_ACCEPTED,
        );
    }

    /**
     * Verify email via signed URL
     *
     * Hit via the link in the verification email. Backed by Laravel's `signed`
     * middleware — tampered/expired URLs respond 403 before this method runs.
     *
     * @urlParam id string required ULID of the user. Example: 01HF5KX9Y6XR7Z9R3E0HK2X6FC
     * @urlParam hash string required `sha1(user.email)` — defence-in-depth on top of the signature. Example: 04b9f5...
     *
     * @authenticated
     *
     * @response 200 scenario="Verified" {
     *   "success": true,
     *   "data": {
     *     "email_verified": true,
     *     "message_key": "messages.auth.email_verified"
     *   }
     * }
     *
     * @response 200 scenario="Already verified" {
     *   "success": true,
     *   "data": {
     *     "email_verified": true,
     *     "message_key": "messages.auth.email_already_verified"
     *   }
     * }
     */
    public function verify(Request $request, string $id, string $hash): Response
    {
        // XHR callers (the frontend re-validating) get JSON and exceptions;
        // browsers hitting the link directly get redirected to the web app's
        // result page so they never see raw JSON.
        $wantsHtml = ! $request->expectsJson()
            || str_contains((string) $request->header('Accept'), 'text/html');

        /** @var User|null $user */
        $user = User::query()->find($id);

        if ($user === null) {
            if ($wantsHtml) {
                return $this->redirectToResult('invalid');
            }

            throw new DomainException(ErrorCode::USER_NOT_FOUND);
        }

        // Defence in depth: the `signed` route middleware already verified
        // the URL signature, but we still recompute the hash on the email
        // address so a signed URL minted for user A can't verify user B
        // even if the IDs were swapped after signing.
        if (! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            if ($wantsHtml) {
                return $this->redirectToResult('invalid');
            }

            throw new DomainException(ErrorCode::AUTH_TOKEN_INVALID);
        }

        if ($user->hasVerifiedEmail()) {
            if ($wantsHtml) {
                return $this->redirectToResult('already');
            }

            return response()->json([
                'email_verified' => true,
                'message_key' => 'messages.auth.email_already_verified',
            ]);
        }

        // The link proves only that whoever opens it reads the inbox. An
        // account registered by someone else has to stay unverified until the
        // owner signs in with the address (ConfirmEmailOwnershipAction drops
        // the registrant's password and sessions then), so only a session of
        // this same account may finish the verification.
        if ($wantsHtml) {
            return $this->redirectToLanding($request, $id, $hash);
        }

        $viewer = $request->user('sanctum');

        if (! $viewer instanceof User) {
            throw new AuthenticationException;
        }

        if (! $viewer->is($user)) {
            throw new DomainException(ErrorCode::FORBIDDEN);
        }

        $user->markEmailAsVerified();
        Event::dispatch(new Verified($user));

        return response()->json([
            'email_verified' => true,
            'message_key' => 'messages.auth.email_verified',
        ]);
    }

    /**
     * Send a browser to the web app's landing page, which repeats the call
     * with the signed-in session (asking the visitor to sign in first).
     */
    private function redirectToLanding(Request $request, string $id, string $hash): RedirectResponse
    {
        $webBase = rtrim((string) config('qbazaar.web_url'), '/');

        return redirect()->away($webBase . '/verify-email?' . http_build_query([
            'id' => $id,
            'hash' => $hash,
            'expires' => (string) $request->query('expires'),
            'signature' => (string) $request->query('signature'),
        ]));
    }

    /**
     * Redirect a browser to the web app's verification-result page.
     */
    private function redirectToResult(string $status): RedirectResponse
    {
        $webBase = rtrim((string) config('qbazaar.web_url'), '/');

        return redirect()->away($webBase . '/verify-email/result?status=' . $status);
    }
}
