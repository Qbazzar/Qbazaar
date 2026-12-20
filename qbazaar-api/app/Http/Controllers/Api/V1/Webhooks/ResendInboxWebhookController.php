<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Webhooks;

use App\Http\Controllers\Controller;
use App\Services\Mailbox\MailboxSettings;
use App\Services\Mailbox\MailboxWebhookHandler;
use App\Services\Mailbox\SvixSignatureVerifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Resend's inbox webhook. Without a signing secret the route does not exist
 * (404), so it can never be driven by an unsigned request; a bad or stale
 * signature is a 401.
 */
class ResendInboxWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        MailboxSettings $settings,
        SvixSignatureVerifier $verifier,
        MailboxWebhookHandler $handler,
    ): JsonResponse {
        $secret = $settings->webhookSecret();
        abort_if($secret === null, 404);

        $id = (string) $request->header('svix-id');

        $valid = $verifier->verify(
            $secret,
            $id,
            (string) $request->header('svix-timestamp'),
            (string) $request->header('svix-signature'),
            $request->getContent(),
            time(),
            (int) config('qbazaar.mailbox.webhook_tolerance_seconds'),
        );

        abort_unless($valid, 401);

        $event = json_decode($request->getContent(), true);
        $handler->handle($id, is_array($event) ? $event : []);

        return response()->json(['status' => 'ok']);
    }
}
