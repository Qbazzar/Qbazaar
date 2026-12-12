<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Webhooks;

use App\Http\Controllers\Controller;
use App\Services\Sms\DeliveryReportApplier;
use App\Services\Sms\InfobipWebhookSecret;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Infobip's delivery-report callback (the `webhooks.delivery.url` we send with each SMS).
 * A wrong secret answers 404 so the route does not reveal itself. Reports
 * are applied idempotently, so Infobip re-delivering one is harmless.
 */
class InfobipDeliveryReportController extends Controller
{
    private const int MAX_REPORTS = 1000;

    public function __invoke(
        Request $request,
        string $secret,
        InfobipWebhookSecret $secrets,
        DeliveryReportApplier $applier,
    ): JsonResponse {
        abort_unless($secrets->matches($secret), 404);

        $results = $request->json('results');
        $reports = is_array($results) ? array_slice(array_values($results), 0, self::MAX_REPORTS) : [];

        $applier->apply($reports);

        return response()->json(['status' => 'ok']);
    }
}
